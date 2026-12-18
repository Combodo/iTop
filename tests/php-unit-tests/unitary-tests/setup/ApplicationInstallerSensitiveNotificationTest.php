<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Setup;

use ApplicationInstaller;
use Combodo\iTop\Core\Config\Sensitive\SensitiveParameters;
use Combodo\iTop\Test\UnitTest\Core\SensitiveConfig\SensitiveConfigLocalFileTrait;
use Combodo\iTop\Test\UnitTest\Core\SensitiveConfig\SensitiveConfigSentMailTrait;
use Combodo\iTop\Test\UnitTest\ItopTestCase;
use Config;

require_once dirname(__DIR__).'/core/SensitiveConfig/SensitiveConfigLocalFileTrait.php';
require_once dirname(__DIR__).'/core/SensitiveConfig/SensitiveConfigSentMailTrait.php';

/** @since 3.2.5 N°10293 */
class ApplicationInstallerSensitiveNotificationTest extends ItopTestCase
{
	use SensitiveConfigLocalFileTrait;
	use SensitiveConfigSentMailTrait;

	private const ENVIRONMENT = 'notification_test_env';
	private const ADMIN = 'sysadmin@example.com';

	private string $sRoot;

	protected function setUp(): void
	{
		parent::setUp();
		$this->RequireOnceItopFile('core/config.class.inc.php');
		$this->RequireOnceItopFile('core/email.class.inc.php');
		$this->RequireOnceItopFile('setup/applicationinstaller.class.inc.php');
		$this->RedirectEmailsToTheMailLog();

		$this->sRoot = sys_get_temp_dir().'/itop-installer-notification-'.bin2hex(random_bytes(6));
		mkdir($this->sRoot, 0700, true);
		$this->SetInstanceSensitiveConfigPath($this->sRoot);
	}

	protected function tearDown(): void
	{
		$this->RestoreInstanceLocalFile();
		$this->RestoreEmailConfiguration();
		rmdir($this->sRoot);
		parent::tearDown();
	}

	private function GetConfig(): Config
	{
		return new Config(null, false);
	}

	/** @return string[] baseline of the previous setup: the current one, without the given parameter */
	private function GetPreviousBaselineWithout(string $sParameter): array
	{
		$aBaseline = SensitiveParameters::FromLocalFile($this->GetConfig()->GetCoreSensitiveKeys(), SensitiveParameters::GetDefaultLocalFilePath())->GetBaseline();

		return array_values(array_diff($aBaseline, [$sParameter]));
	}

	public function testNothingIsSentWhenTheListHasNotChanged(): void
	{
		SensitiveParameters::WriteLocalFile($this->sRoot, [self::ADMIN]);
		$aBaseline = $this->GetPreviousBaselineWithout('');

		$this->InvokeNonPublicStaticMethod(ApplicationInstaller::class, 'NotifySensitiveListChanged', [$this->GetConfig(), self::ENVIRONMENT, $aBaseline]);

		$this->assertSame('', $this->GetSentMail());
	}

	public function testAdministratorIsToldAboutTheNewParameters(): void
	{
		SensitiveParameters::WriteLocalFile($this->sRoot, [self::ADMIN]);
		$aPrevious = $this->GetPreviousBaselineWithout('email_transport_smtp.password');

		$this->InvokeNonPublicStaticMethod(ApplicationInstaller::class, 'NotifySensitiveListChanged', [$this->GetConfig(), self::ENVIRONMENT, $aPrevious]);

		$sMail = $this->GetSentMail();
		$this->assertStringContainsString(self::ADMIN, $sMail);
		$this->assertMatchesRegularExpression('/^- email_transport_smtp\.password\s+<== \S+/m', $sMail);
		$this->assertDoesNotMatchRegularExpression('/^- db_pwd\s+<==/m', $sMail, 'only the new parameters are highlighted');
	}

	public function testNothingIsSentWithoutAdministratorEmail(): void
	{
		SensitiveParameters::WriteLocalFile($this->sRoot, []);
		$aPrevious = $this->GetPreviousBaselineWithout('email_transport_smtp.password');

		$this->InvokeNonPublicStaticMethod(ApplicationInstaller::class, 'NotifySensitiveListChanged', [$this->GetConfig(), self::ENVIRONMENT, $aPrevious]);

		$this->assertSame('', $this->GetSentMail());
	}

	public function testAdministratorReceivesTheInstructionsOfANewStore(): void
	{
		SensitiveParameters::WriteLocalFile($this->sRoot, [self::ADMIN]);

		$this->InvokeNonPublicStaticMethod(ApplicationInstaller::class, 'NotifySensitiveConfigAdministrators', [$this->GetConfig(), self::ENVIRONMENT, [self::ADMIN]]);

		$sMail = $this->GetSentMail();
		$this->assertStringContainsString(self::ADMIN, $sMail);
		$this->assertStringContainsString($this->sRoot.'/'.self::ENVIRONMENT.'/', $sMail, 'the location of the sensitive configuration file is given');
		$this->assertStringContainsString('db_pwd', $sMail);
	}
}
