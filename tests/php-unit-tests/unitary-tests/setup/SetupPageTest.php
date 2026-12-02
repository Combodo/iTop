<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     https://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Setup;

use Combodo\iTop\Application\UI\Base\Component\Alert\Alert;
use Combodo\iTop\Application\UI\Base\Component\Html\Html;
use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;
use Combodo\iTop\Core\Config\Sensitive\SensitiveParameters;
use Config;
use Dict;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use SetupLog;
use SetupPage;
use Combodo\iTop\Test\UnitTest\Core\SensitiveConfig\SensitiveConfigLocalFileTrait;

require_once dirname(__DIR__).'/core/SensitiveConfig/SensitiveConfigLocalFileTrait.php';

/** @since 3.2.4 N°10293 */
class SetupPageTest extends TestCase
{
	use SensitiveConfigLocalFileTrait;

	/** @since 3.2.4 N°10293 */
	private string $sRoot;
	/** @var array<string, mixed> @since 3.2.4 N°10293 */
	private array $aDictionaryState;
	/** @var mixed @since 3.2.4 N°10293 */
	private $oPreviousSetupLog;

	/** @since 3.2.4 N°10293 */
	protected function setUp(): void
	{
		parent::setUp();
		require_once dirname(__DIR__, 4).'/approot.inc.php';
		require_once APPROOT.'core/config.class.inc.php';
		require_once APPROOT.'core/dict.class.inc.php';
		require_once APPROOT.'core/log.class.inc.php';
		$oLogProperty = new ReflectionProperty(SetupLog::class, 'm_oFileLog');
		$oLogProperty->setAccessible(true);
		$this->oPreviousSetupLog = $oLogProperty->getValue();
		require_once APPROOT.'setup/setuppage.class.inc.php';
		foreach (['m_aData', 'm_aLanguages', 'm_sDefaultLanguage', 'm_sCurrentLanguage', 'm_oApcService'] as $sProperty) {
			$oProperty = new ReflectionProperty(Dict::class, $sProperty);
			$oProperty->setAccessible(true);
			$this->aDictionaryState[$sProperty] = $oProperty->getValue();
		}
		Dict::SetLanguagesList([]);
		(new ReflectionProperty(Dict::class, 'm_aData'))->setValue(null, []);
		(new ReflectionProperty(Dict::class, 'm_sDefaultLanguage'))->setValue(null, 'EN US');
		Dict::SetUserLanguage(null);
		$this->sRoot = sys_get_temp_dir().'/itop-setup-notice-'.bin2hex(random_bytes(6));
		mkdir($this->sRoot.'/production', 0700, true);
		$this->SetInstanceSensitiveConfigPath($this->sRoot);
	}

	/** @since 3.2.4 N°10293 */
	protected function tearDown(): void
	{
		foreach ($this->aDictionaryState as $sProperty => $value) {
			$oProperty = new ReflectionProperty(Dict::class, $sProperty);
			$oProperty->setAccessible(true);
			$oProperty->setValue(null, $value);
		}
		$oLogProperty = new ReflectionProperty(SetupLog::class, 'm_oFileLog');
		$oLogProperty->setAccessible(true);
		$oLogProperty->setValue(null, $this->oPreviousSetupLog);
		$this->RestoreInstanceLocalFile();
		$sStore = $this->sRoot.'/production/'.SensitiveConfigStore::FILE_NAME;
		if (is_file($sStore)) {
			unlink($sStore);
		}
		rmdir($this->sRoot.'/production');
		rmdir($this->sRoot);
		parent::tearDown();
	}

	/** @since 3.2.4 N°10293 */
	private function GetNoticeContent(string $sMode, string $sEnvironment = 'production'): string
	{
		$oNotice = null;
		$oPage = $this->getMockBuilder(SetupPage::class)->disableOriginalConstructor()->onlyMethods(['AddUiBlock'])->getMock();
		$oPage->expects($this->once())->method('AddUiBlock')->willReturnCallback(static function (Alert $oAlert) use (&$oNotice): Alert {
			$oNotice = $oAlert;
			return $oAlert;
		});
		$oPage->AddSensitiveConfigInformation($sMode, $sEnvironment);
		$this->assertInstanceOf(Alert::class, $oNotice);
		$this->assertSame(Alert::ENUM_COLOR_SCHEME_INFORMATION, $oNotice->GetColor());
		$this->assertTrue($oNotice->IsCollapsible());
		$this->assertFalse($oNotice->IsOpenedByDefault());
		$aSubBlocks = array_values($oNotice->GetSubBlocks());
		$this->assertCount(1, $aSubBlocks);
		$this->assertInstanceOf(Html::class, $aSubBlocks[0]);
		$sContent = $aSubBlocks[0]->GetHtml();
		$this->assertStringContainsString('system administrator with filesystem access', $sContent);
		$oParameters = SensitiveParameters::FromLocalFile((new Config(null, false))->GetCoreSensitiveKeys());
		foreach ($oParameters->GetEffective() as $sKey) {
			$this->assertStringContainsString($sKey, $sContent);
		}
		return $sContent;
	}

	/** @since 3.2.4 N°10293 */
	public function testAddSensitiveConfigInformationForNewInstallationIsReadOnly(): void
	{
		$sContent = $this->GetNoticeContent('install');
		$this->assertStringContainsString('setup will automatically create', $sContent);
		$this->assertStringNotContainsString('--fix', $sContent);
		$this->assertSame(['.', '..'], scandir($this->sRoot.'/production'));
	}

	/** @since 3.2.4 N°10293 */
	public function testAddSensitiveConfigInformationForExistingInstallationEncouragesManualActivation(): void
	{
		$sContent = $this->GetNoticeContent('upgrade');
		$this->assertStringContainsString('recommended for existing installations', $sContent);
		$this->assertStringContainsString('does not enable it automatically', $sContent);
		$this->assertStringContainsString('php setup/validate-sensitive-config.php --fix --env=production', $sContent);
		$this->assertStringContainsString('APPLY', $sContent);
		$this->assertStringContainsString($this->sRoot.'/production/'.SensitiveConfigStore::FILE_NAME, $sContent);
		$this->assertSame(['.', '..'], scandir($this->sRoot.'/production'));
	}

	/** @since 3.2.4 N°10293 */
	public function testAddSensitiveConfigInformationForActiveStoreDoesNotReadValues(): void
	{
		$sPath = $this->sRoot.'/production/'.SensitiveConfigStore::FILE_NAME;
		$sContents = "WITNESS_CONTENTS: [invalid yaml\n";
		file_put_contents($sPath, $sContents);
		$sContent = $this->GetNoticeContent('upgrade');
		$this->assertStringContainsString('Separate configuration is enabled', $sContent);
		$this->assertStringNotContainsString('--fix', $sContent);
		$this->assertStringNotContainsString('WITNESS', $sContent);
		$this->assertSame($sContents, file_get_contents($sPath));
	}

	/** @since 3.2.4 N°10293 */
	public function testAddSensitiveConfigInformationKeepsExistingDictionaryEntries(): void
	{
		Dict::SetLanguagesList(['EN US' => ['description' => 'English', 'localized_description' => 'English']]);
		Dict::SetEntries('EN US', ['Test:ExistingLabel' => 'Existing label']);
		$this->GetNoticeContent('upgrade');
		$this->assertSame('Existing label', Dict::S('Test:ExistingLabel'));
	}

	/** @since 3.2.4 N°10293 */
	public function testAddSensitiveConfigInformationEscapesThePathAndUsesTheRequestedEnvironment(): void
	{
		$this->SetInstanceSensitiveConfigPath($this->sRoot.'/folder<&>');
		$sContent = $this->GetNoticeContent('upgrade', 'test_env');
		$this->assertStringContainsString('/folder&lt;&amp;&gt;/test_env/'.SensitiveConfigStore::FILE_NAME, $sContent);
		$this->assertStringContainsString('--fix --env=test_env', $sContent);
		$this->assertStringNotContainsString('folder<&>', $sContent);
	}

	/** @since 3.2.4 N°10293 */
	public function testSetupNoticeDictionariesAreCompleteAndReturnTheirEntries(): void
	{
		$aEnglish = require APPROOT.'dictionaries/en.dictionary.itop.setup.php';
		$aFiles = glob(APPROOT.'dictionaries/*.dictionary.itop.setup.php');
		$this->assertCount(17, $aFiles);
		foreach ($aFiles as $sFile) {
			$aEntries = require $sFile;
			$this->assertSame(array_keys($aEnglish), array_keys($aEntries), $sFile);
			$this->assertStringContainsString('%1$s', $aEntries['Setup:SensitiveConfig:Parameters'], $sFile);
			$this->assertStringContainsString('%1$s', $aEntries['Setup:SensitiveConfig:Path'], $sFile);
			$this->assertStringContainsString('--fix --env=%1$s', $aEntries['Setup:SensitiveConfig:Activation'], $sFile);
			$this->assertStringContainsString('%1$s', $aEntries['Setup:SensitiveConfig:Check:NotWritable'], $sFile);
			$this->assertStringContainsString('--fix --env=%2$s', $aEntries['Setup:SensitiveConfig:Check:NotWritable'], $sFile);
		}
	}

	/** @since 3.2.4 N°10293 */
	public function testAddSensitiveConfigInformationWithInvalidLocationDisplaysAWarning(): void
	{
		$this->SetInstanceSensitiveConfigPath('relative/path');
		$oNotice = null;
		$oPage = $this->getMockBuilder(SetupPage::class)->disableOriginalConstructor()->onlyMethods(['AddUiBlock'])->getMock();
		$oPage->expects($this->once())->method('AddUiBlock')->willReturnCallback(static function (Alert $oAlert) use (&$oNotice): Alert {
			$oNotice = $oAlert;
			return $oAlert;
		});
		$oPage->AddSensitiveConfigInformation('upgrade');
		$this->assertSame(Alert::ENUM_COLOR_SCHEME_WARNING, $oNotice->GetColor());
		$this->assertStringContainsString('absolute path', array_values($oNotice->GetSubBlocks())[0]->GetHtml());
	}

	/**
	 * @return array<string, string[]> step class => first argument of each AddSensitiveConfigInformation() call in Display()
	 * @since 3.2.4 N°10293
	 */
	private function GetNoticeCallsByStep(): array
	{
		$aNodes = (new ParserFactory())->create(ParserFactory::PREFER_PHP7)->parse(file_get_contents(APPROOT.'setup/wizardsteps.class.inc.php'));
		$oFinder = new NodeFinder();
		$aCallsByStep = [];
		foreach ($oFinder->findInstanceOf($aNodes, Node\Stmt\Class_::class) as $oClass) {
			$oDisplay = $oClass->getMethod('Display');
			if ($oDisplay === null) {
				continue;
			}
			$aCalls = $oFinder->find($oDisplay, static fn (Node $oNode): bool =>
				$oNode instanceof Node\Expr\MethodCall && $oNode->name instanceof Node\Identifier
				&& $oNode->name->toString() === 'AddSensitiveConfigInformation');
			foreach ($aCalls as $oCall) {
				$oArg = $oCall->getArgs()[0]->value;
				$aCallsByStep[$oClass->name->toString()][] = ($oArg instanceof Node\Scalar\String_) ? $oArg->value : 'dynamic';
			}
		}

		return $aCallsByStep;
	}

	/** @since 3.2.4 N°10293 */
	public function testUpgradeIsInformedOnTheUpgradeInformationAndInstallationOnTheLastScreen(): void
	{
		$this->assertSame([
			'WizStepDetectedInfo' => ['upgrade'],
			'WizStepSummary' => ['dynamic'],
			'WizStepDone' => ['install'],
		], $this->GetNoticeCallsByStep());
	}
}
