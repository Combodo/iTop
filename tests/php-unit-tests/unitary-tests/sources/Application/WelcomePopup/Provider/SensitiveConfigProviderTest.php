<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Sources\Application\WelcomePopup\Provider;

use ApplicationMenu;
use Combodo\iTop\Application\WelcomePopup\Provider\SensitiveConfigProvider;
use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;
use Combodo\iTop\Test\UnitTest\Core\SensitiveConfig\SensitiveConfigLocalFileTrait;
use Combodo\iTop\Test\UnitTest\ItopDataTestCase;
use UserRights;
use utils;

require_once dirname(__DIR__, 4).'/core/SensitiveConfig/SensitiveConfigLocalFileTrait.php';

/** @since 3.2.5 N°10293 */
class SensitiveConfigProviderTest extends ItopDataTestCase
{
	use SensitiveConfigLocalFileTrait;

	/** @since 3.2.5 N°10293 */
	private string $sRoot;

	/** @since 3.2.5 N°10293 */
	protected function setUp(): void
	{
		parent::setUp();
		$this->sRoot = sys_get_temp_dir().'/itop-welcome-popup-'.bin2hex(random_bytes(6));
		mkdir($this->sRoot.'/'.utils::GetCurrentEnvironment(), 0700, true);
		$this->SetInstanceSensitiveConfigPath($this->sRoot);
	}

	/** @since 3.2.5 N°10293 */
	protected function tearDown(): void
	{
		$this->RestoreInstanceLocalFile();
		@unlink($this->GetStorePath());
		rmdir($this->sRoot.'/'.utils::GetCurrentEnvironment());
		rmdir($this->sRoot);
		parent::tearDown();
	}

	/** @since 3.2.5 N°10293 */
	private function GetStorePath(): string
	{
		return $this->sRoot.'/'.utils::GetCurrentEnvironment().'/'.SensitiveConfigStore::FILE_NAME;
	}

	/** @since 3.2.5 N°10293 */
	private function MakeProvider(bool $bIsConfigEditorAllowed): SensitiveConfigProvider
	{
		return new class ($bIsConfigEditorAllowed) extends SensitiveConfigProvider {
			public function __construct(private readonly bool $bAllowed)
			{
			}

			protected function IsConfigEditorAllowed(): bool
			{
				return $this->bAllowed;
			}
		};
	}

	/** @since 3.2.5 N°10293 */
	public function testNoMessageWhenTheConfigEditorIsNotAllowed(): void
	{
		file_put_contents($this->GetStorePath(), "db_pwd: WITNESS_SECRET\n");
		$this->assertSame([], $this->MakeProvider(false)->GetMessages());
	}

	/** @since 3.2.5 N°10293 */
	public function testAvailabilityMessageWhenTheStoreIsNotActive(): void
	{
		$aMessages = $this->MakeProvider(true)->GetMessages();
		$this->assertCount(1, $aMessages);
		$this->assertSame(SensitiveConfigProvider::MESSAGE_ID_AVAILABLE, $aMessages[0]->GetID());
		$this->assertStringContainsString('exec_module=itop-config&amp;exec_page=config.php', $aMessages[0]->GetDescription());
	}

	/** @since 3.2.5 N°10293 */
	public function testActiveMessageNeverDisplaysValues(): void
	{
		file_put_contents($this->GetStorePath(), "db_pwd: WITNESS_SECRET\n");
		$aMessages = $this->MakeProvider(true)->GetMessages();
		$this->assertCount(1, $aMessages);
		$this->assertSame(SensitiveConfigProvider::MESSAGE_ID_ACTIVE, $aMessages[0]->GetID());
		$this->assertStringNotContainsString('WITNESS', $aMessages[0]->GetDescription());
	}

	/** @since 3.2.5 N°10293 */
	public function testKeysAreFoldedAfterTheFirstOnesAndEscaped(): void
	{
		$sShort = SensitiveConfigProvider::MakeKeysHtml(['a', 'b']);
		$this->assertStringNotContainsString('<details', $sShort);
		$this->assertSame(2, substr_count($sShort, '<li>'));

		$aKeys = ['<b>x</b>', 'k2', 'k3', 'k4', 'k5', 'k6', 'k7'];
		$sHtml = SensitiveConfigProvider::MakeKeysHtml($aKeys);
		$this->assertSame(7, substr_count($sHtml, '<li>'));
		$this->assertStringNotContainsString('<b>', $sHtml);
		[$sVisible, $sFolded] = explode('<details', $sHtml, 2);
		$this->assertSame(SensitiveConfigProvider::VISIBLE_KEYS_COUNT, substr_count($sVisible, '<li>'));
		$this->assertSame(2, substr_count($sFolded, '<li>'));
	}

	/** @since 3.2.5 N°10293 */
	public function testNoMessageWhenTheLocationIsInvalid(): void
	{
		$this->SetInstanceSensitiveConfigPath('relative/path');
		$this->assertSame([], $this->MakeProvider(true)->GetMessages());
	}

	/**
	 * @dataProvider ConfigEditorAccessProvider
	 * @since 3.2.5 N°10293
	 */
	public function testConfigEditorAccessFollowsTheMenuRights(string $sProfile, bool $bExpected): void
	{
		$oUser = $this->CreateContactlessUser('user-'.uniqid(), self::$aURP_Profiles[$sProfile], 'Abcd1234@xyz!');
		UserRights::Login($oUser->Get('login'));

		// The menus are built once per process for the user logged in at that time: rebuild them for this profile
		$aSavedState = [ApplicationMenu::$bAdditionalMenusLoaded, ApplicationMenu::$aRootMenus, ApplicationMenu::$aMenusIndex, ApplicationMenu::$aMenusById];
		ApplicationMenu::$bAdditionalMenusLoaded = false;
		ApplicationMenu::$aRootMenus = [];
		ApplicationMenu::$aMenusIndex = [];
		ApplicationMenu::$aMenusById = [];
		try {
			$this->assertSame($bExpected, $this->InvokeNonPublicMethod(SensitiveConfigProvider::class, 'IsConfigEditorAllowed', new SensitiveConfigProvider(), []));
		} finally {
			[ApplicationMenu::$bAdditionalMenusLoaded, ApplicationMenu::$aRootMenus, ApplicationMenu::$aMenusIndex, ApplicationMenu::$aMenusById] = $aSavedState;
		}
	}

	/** @since 3.2.5 N°10293 */
	public function ConfigEditorAccessProvider(): array
	{
		return [
			'administrator' => ['Administrator', true],
			'agent' => ['Service Desk Agent', false],
		];
	}
}
