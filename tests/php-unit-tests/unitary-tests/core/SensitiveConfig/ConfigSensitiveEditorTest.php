<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Core\SensitiveConfig;

use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigReconciler;
use Config;
use PhpParser\ConstExprEvaluator;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/SensitiveConfigTestTrait.php';

/** @since 3.2.5 N°10293 */
class ConfigSensitiveEditorTest extends TestCase
{
	use SensitiveConfigTestTrait;

	/** @since 3.2.5 N°10293 */
	protected function setUp(): void
	{
		parent::setUp();
		require_once dirname(__DIR__, 5).'/approot.inc.php';
		require_once APPROOT.'core/config.class.inc.php';
		$this->CreateFixtureDir();
	}

	/** @since 3.2.5 N°10293 */
	protected function tearDown(): void
	{
		$this->RemoveFixtureDir();
		parent::tearDown();
	}

	/** @since 3.2.5 N°10293 */
	public function testGetDeclassifiedKeysInSensitiveStoreIncludesCoreAndModuleNamesOnly(): void
	{
		$sConfig = $this->WriteConfigFile(['encryption_key' => 'key']);
		$oStore = $this->CreateStore(
			"db_pwd: WITNESS_DB\nencryption_key: key\nauthent-ldap.default_pwd: WITNESS_LDAP\nunknown.parameter: WITNESS_UNKNOWN\n",
			"-authent-ldap.default_pwd\n-db_pwd\n-combodo-saml.privatekey\n"
		);
		$oConfig = new Config($sConfig, true, $oStore);
		$this->assertSame(['authent-ldap.default_pwd', 'db_pwd'], $oConfig->GetDeclassifiedKeysInSensitiveStore());
		$this->assertStringNotContainsString('WITNESS', implode(', ', $oConfig->GetDeclassifiedKeysInSensitiveStore()));
	}

	/** @since 3.2.5 N°10293 */
	public function testGetDeclassifiedKeysInSensitiveStoreIncludesCoreParametersThatAreNotClassified(): void
	{
		$sConfig = $this->WriteConfigFile(['encryption_key' => 'key']);
		$oStore = $this->CreateStore("encryption_key: key\nshortcut_actions: 'UI:Menu:Modify'\n", "");
		$this->assertSame(['shortcut_actions'], (new Config($sConfig, true, $oStore))->GetDeclassifiedKeysInSensitiveStore());
	}

	/** @since 3.2.5 N°10293 */
	public function testGetDeclassifiedKeysInSensitiveStoreIsEmptyWithoutYaml(): void
	{
		$sConfig = $this->WriteConfigFile(['encryption_key' => 'key']);
		$oStore = $this->CreateStore(null, "-authent-ldap.default_pwd\n");
		$this->assertSame([], (new Config($sConfig, true, $oStore))->GetDeclassifiedKeysInSensitiveStore());
	}

	/** @since 3.2.5 N°10293 */
	public function testGetDeclassifiedKeysInSensitiveStoreIsEmptyForClassifiedOrAbsentKeys(): void
	{
		$sConfig = $this->WriteConfigFile(['encryption_key' => 'key']);
		$oStore = $this->CreateStore("encryption_key: key\nauthent-ldap.default_pwd: WITNESS_LDAP\n", "-db_pwd\n");
		$this->assertSame([], (new Config($sConfig, true, $oStore))->GetDeclassifiedKeysInSensitiveStore());
	}

	/** @since 3.2.5 N°10293 */
	public function testModuleSettingDescriptionsAndDefaultsAreWrittenAsComments(): void
	{
		$sConfig = $this->WriteConfigFile(['encryption_key' => 'key'], ['my-module' => ['with_description' => 'a', 'without' => 'b']]);
		$oConfig = new class ($sConfig, true) extends Config {
			protected static function ReadModuleSettingsDefinitions(array $aModuleNames, bool $bWithDefaults = false): array
			{
				return ['my-module.with_description' => ['description' => "First line\n  second line", 'default' => ['log', 'xml']]];
			}
		};
		$sContent = $oConfig->RenderFileContent();
		$this->assertStringContainsString("\t\t// with_description: First line second line\n\t\t//\tdefault: array (\n\t\t//\t\t  0 => 'log',\n\t\t//\t\t  1 => 'xml',\n\t\t//\t\t)\n\t\t'with_description' => 'a',", $sContent);
		$this->assertStringNotContainsString('// without', $sContent);
	}

	/** @since 3.2.5 N°10293 */
	public function testGetLocallyAddedSensitiveKeysIgnoresDefaultAndRemovedParameters(): void
	{
		$sConfig = $this->WriteConfigFile(['encryption_key' => 'key']);
		$oStore = $this->CreateStore("encryption_key: key\n", "+custom.added\n+php_path\n+removed.too\n-removed.too\n");
		$oConfig = new Config($sConfig, true, $oStore);
		$this->assertSame(['custom.added'], $oConfig->GetLocallyAddedSensitiveKeys());
	}

	/** @since 3.2.5 N°10293 */
	public function testGetSensitiveKeysDescriptionsUsesTheSettingDescriptionAndIgnoresUnknownKeys(): void
	{
		$sConfig = $this->WriteConfigFile(['encryption_key' => 'key']);
		$oConfig = new Config($sConfig, true, $this->CreateStore("encryption_key: key\n", ''));
		$aDescriptions = $oConfig->GetSensitiveKeysDescriptions(['php_path', 'unknown.key', 'no_such_parameter']);
		$this->assertSame(['php_path'], array_keys($aDescriptions));
		$this->assertNotSame('', $aDescriptions['php_path']);
	}

	/** @since 3.2.5 N°10293 */
	public function testGetExcludedSensitiveKeysListsDefaultSensitiveParametersRemovedThroughLocalFile(): void
	{
		$sConfig = $this->WriteConfigFile(['encryption_key' => 'key']);
		$oStore = $this->CreateStore("encryption_key: key\n", "-php_path\n-db_pwd\n-not.a_default_one\n+custom.added\n");
		$oConfig = new Config($sConfig, true, $oStore);
		$this->assertSame(['db_pwd', 'php_path'], $oConfig->GetExcludedSensitiveKeys());
		$this->assertNotContains('db_pwd', $oConfig->GetSensitiveKeys());
	}

	/** @since 3.2.5 N°10293 */
	public function testReconciliationClearsDeclassifiedNamesAndMakesModuleSettingVisible(): void
	{
		$sConfig = $this->WriteConfigFile(['encryption_key' => 'key', 'db_pwd' => 'pwd'] + $this->GetDBSettings());
		$sYaml = "encryption_key: key\nauthent-ldap.default_pwd: WITNESS_LDAP\n";
		$sLocal = "-authent-ldap.default_pwd\n";
		$oStore = $this->CreateStore($sYaml, $sLocal);
		$this->assertSame(['authent-ldap.default_pwd'], (new Config($sConfig, true, $oStore))->GetDeclassifiedKeysInSensitiveStore());
		$oReconciler = new SensitiveConfigReconciler($sConfig, $oStore);
		$this->assertSame([], $oReconciler->GetErrors());
		$oReconciler->Apply('APPLY');
		$oConfig = new Config($sConfig, true, $this->CreateStore(null));
		$this->assertSame([], $oConfig->GetDeclassifiedKeysInSensitiveStore());
		$this->assertSame('WITNESS_LDAP', $oConfig->GetModuleSetting('authent-ldap', 'default_pwd'));
		$this->assertStringContainsString("'default_pwd' => 'WITNESS_LDAP'", $oConfig->RenderFileContent());
	}

	/** @since 3.2.5 N°10293 */
	public function testGetAddedSensitiveKeysMissingFromStoreListsOnlyAddedKeysSetNowhere(): void
	{
		// app_icon_url: missing everywhere; max_display_limit: in the YAML; app_root_url: still in the config file (reported as shadowed); db_tls.ca: added then removed
		$sConfig = $this->WriteConfigFile(['encryption_key' => 'key', 'app_root_url' => 'WITNESS_URL']);
		$oStore = $this->CreateStore("encryption_key: key
max_display_limit: 42
", "+app_icon_url
+max_display_limit
+app_root_url
+db_tls.ca
-db_tls.ca
");
		$oConfig = new Config($sConfig, true, $oStore);
		$this->assertSame(['app_icon_url'], $oConfig->GetAddedSensitiveKeysMissingFromStore());
		$this->assertContains('app_root_url', $oConfig->GetShadowedSensitiveKeys());
	}

	/** @since 3.2.5 N°10293 */
	public function testGetAddedSensitiveKeysMissingFromStoreIsEmptyWithoutYaml(): void
	{
		$sConfig = $this->WriteConfigFile(['encryption_key' => 'key']);
		$oStore = $this->CreateStore(null, "+app_icon_url
");
		$this->assertSame([], (new Config($sConfig, true, $oStore))->GetAddedSensitiveKeysMissingFromStore());
	}

	/**
	 * @since 3.2.5 N°10293
	 * @dataProvider WarningDictionaryEntriesProvider
	 */
	public function testSensitiveWarningTranslationsContainNamesAndEnvironment(string $sCode): void
	{
		$oParser = (new ParserFactory())->create(ParserFactory::PREFER_PHP7);
		foreach (glob(APPROOT.'datamodels/2.x/itop-config/dictionaries/*.php') as $sFile) {
			$aNodes = $oParser->parse(file_get_contents($sFile));
			$aEntries = (new NodeFinder())->find($aNodes, static fn (Node $oNode): bool =>
				$oNode instanceof Node\Expr\ArrayItem && $oNode->key instanceof Node\Scalar\String_
				&& $oNode->key->value === $sCode);
			$this->assertCount(1, $aEntries, $sFile);
			$sMessage = (new ConstExprEvaluator())->evaluateDirectly($aEntries[0]->value);
			$this->assertStringContainsString('%1$s', $sMessage, $sFile);
			$this->assertStringContainsString('%2$s', $sMessage, $sFile);
		}
	}

	/** @since 3.2.5 N°10293 */
	public function WarningDictionaryEntriesProvider(): array
	{
		return [
			'added but missing from the store' => ['config-sensitive-added-missing-from-store'],
		];
	}

	/** @since 3.2.5 N°10293 */
	public function testWarningTranslationsContainNamesAndEnvironmentSpecificAction(): void
	{
		$oParser = (new ParserFactory())->create(ParserFactory::PREFER_PHP7);
		foreach (glob(APPROOT.'datamodels/2.x/itop-config/dictionaries/*.php') as $sFile) {
			$aNodes = $oParser->parse(file_get_contents($sFile));
			$aEntries = (new NodeFinder())->find($aNodes, static fn (Node $oNode): bool =>
				$oNode instanceof Node\Expr\ArrayItem && $oNode->key instanceof Node\Scalar\String_
				&& $oNode->key->value === 'config-sensitive-declassified-in-store');
			$this->assertCount(1, $aEntries, $sFile);
			$sMessage = (new ConstExprEvaluator())->evaluateDirectly($aEntries[0]->value);
			$this->assertStringContainsString('%1$s', $sMessage, $sFile);
			$this->assertStringContainsString('--fix --env=%2$s', $sMessage, $sFile);
		}
	}
}
