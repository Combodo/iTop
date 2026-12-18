<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Core\SensitiveConfig;

use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigAdminNotifier;
use Combodo\iTop\Test\UnitTest\ItopTestCase;
use Config;
use utils;

require_once __DIR__.'/SensitiveConfigSentMailTrait.php';
require_once __DIR__.'/SensitiveConfigTestTrait.php';

/** @since 3.2.5 N°10293 */
class SensitiveConfigAdminNotifierTest extends ItopTestCase
{
	use SensitiveConfigSentMailTrait;
	use SensitiveConfigTestTrait;

	private const STORE_FILE = '/etc/itop/production/sensitive-config-itop.yml';
	private const LOCAL_FILE = '/var/www/itop/data/sensitive.parameters.env.local';

	protected function setUp(): void
	{
		parent::setUp();
		$this->RequireOnceItopFile('core/config.class.inc.php');
		$this->RequireOnceItopFile('core/email.class.inc.php');
		$this->RedirectEmailsToTheMailLog();
		$this->CreateFixtureDir();
	}

	protected function tearDown(): void
	{
		$this->RestoreEmailConfiguration();
		$this->RemoveFixtureDir();
		parent::tearDown();
	}

	public function testNothingIsSentWithoutRecipient(): void
	{
		$this->assertSame([], SensitiveConfigAdminNotifier::Notify([], self::STORE_FILE, self::LOCAL_FILE, ['db_pwd']));
		$this->assertSame([], SensitiveConfigAdminNotifier::NotifyListChanged([], self::STORE_FILE, self::LOCAL_FILE, ['db_pwd'], ['db_pwd'], []));
		$this->assertSame('', $this->GetSentMail());
	}

	public function testNotifyTellsWhereTheFileIsAndWhichParametersAreInIt(): void
	{
		$this->assertSame([], SensitiveConfigAdminNotifier::Notify(['sysadmin@example.com'], self::STORE_FILE, self::LOCAL_FILE, ['db_pwd', 'db_host']));

		$sMail = $this->GetSentMail();
		$this->assertStringContainsString('sysadmin@example.com', $sMail);
		$this->assertStringContainsString(self::STORE_FILE, $sMail);
		$this->assertStringContainsString(self::LOCAL_FILE, $sMail);
		$this->assertStringContainsString('db_pwd, db_host', $sMail);
	}

	public function testNotifyListChangedHighlightsTheNewParametersOnly(): void
	{
		$aIssues = SensitiveConfigAdminNotifier::NotifyListChanged(
			['sysadmin@example.com', 'backup@example.com'],
			self::STORE_FILE,
			self::LOCAL_FILE,
			['db_host', 'db_pwd', 'app_root_url'],
			['app_root_url'],
			['old_param']
		);
		$this->assertSame([], $aIssues);

		$sMail = $this->GetSentMail();
		$this->assertStringContainsString('backup@example.com', $sMail);
		$this->assertMatchesRegularExpression('/^- app_root_url\s+<== \S+/m', $sMail, 'the new parameter is highlighted');
		$this->assertMatchesRegularExpression('/^- db_host\s*$/m', $sMail, 'the other parameters are listed as is');
		$this->assertMatchesRegularExpression('/^- db_pwd\s*$/m', $sMail);
		$this->assertStringContainsString('old_param', $sMail, 'the parameters no longer sensitive are mentioned');
	}

	public function testNotifyListChangedDoesNotMentionRemovedParametersWhenThereIsNone(): void
	{
		SensitiveConfigAdminNotifier::NotifyListChanged(['sysadmin@example.com'], self::STORE_FILE, self::LOCAL_FILE, ['db_host'], ['db_host'], []);

		$this->assertStringNotContainsString('old_param', $this->GetSentMail());
	}

	public function testSendingFailureIsReturnedAndNeverThrown(): void
	{
		$oConfig = utils::GetConfig();
		$oConfig->Set('email_transport', 'SMTP');
		$oConfig->Set('email_transport_smtp.host', '127.0.0.1');
		$oConfig->Set('email_transport_smtp.port', '1');

		$aIssues = SensitiveConfigAdminNotifier::Notify(['sysadmin@example.com'], self::STORE_FILE, self::LOCAL_FILE, ['db_pwd']);

		$this->assertNotEmpty($aIssues);
	}

	/** @since 3.2.5 N°10293 */
	public function testNotifyConfigurationWarningsNamesTheParametersAndNeverTheirValues(): void
	{
		$oConfig = $this->LoadConfigWithWarnings("ITOP_SENSITIVE_ADMIN_EMAIL=sysadmin@example.com\n-authent-ldap.default_pwd\n");

		$aResult = SensitiveConfigAdminNotifier::NotifyConfigurationWarnings($oConfig, $oConfig->GetSensitiveConfigStore(), 'production');

		$this->assertSame(['outcome' => SensitiveConfigAdminNotifier::OUTCOME_SENT, 'issues' => []], $aResult);
		$sMail = $this->GetSentMail();
		$this->assertStringContainsString('sysadmin@example.com', $sMail);
		$this->assertStringContainsString($oConfig->GetSensitiveConfigStore()->GetPath(), $sMail);
		$this->assertStringContainsString('db_pwd', $sMail, 'parameter still in the configuration file');
		$this->assertStringContainsString('authent-ldap.default_pwd', $sMail, 'parameter declassified but still in the store');
		$this->assertStringContainsString('php setup/validate-sensitive-config.php --fix --env=production', $sMail);
		$this->assertStringNotContainsString('WITNESS', $sMail);
	}

	/** @since 3.2.5 N°10293 */
	public function testNotifyConfigurationWarningsSendsNothingWhenThereIsNothingToReport(): void
	{
		$sConfig = $this->WriteConfigFile(['max_display_limit' => 20]);
		$oStore = $this->CreateStore("encryption_key: key\n", "ITOP_SENSITIVE_ADMIN_EMAIL=sysadmin@example.com\n");

		$aResult = SensitiveConfigAdminNotifier::NotifyConfigurationWarnings(new Config($sConfig, true, $oStore), $oStore, 'production');

		$this->assertSame(SensitiveConfigAdminNotifier::OUTCOME_NOTHING_TO_REPORT, $aResult['outcome']);
		$this->assertSame('', $this->GetSentMail());
	}

	/** @since 3.2.5 N°10293 */
	public function testNotifyConfigurationWarningsReportsTheAbsenceOfRecipient(): void
	{
		$oConfig = $this->LoadConfigWithWarnings("-authent-ldap.default_pwd\n");

		$aResult = SensitiveConfigAdminNotifier::NotifyConfigurationWarnings($oConfig, $oConfig->GetSensitiveConfigStore(), 'production');

		$this->assertSame(SensitiveConfigAdminNotifier::OUTCOME_NO_RECIPIENT, $aResult['outcome']);
		$this->assertSame('', $this->GetSentMail());
	}

	/** @since 3.2.5 N°10293 */
	public function testNotifyConfigurationWarningsReportsASendingFailure(): void
	{
		$oConfig = $this->LoadConfigWithWarnings("ITOP_SENSITIVE_ADMIN_EMAIL=sysadmin@example.com\n");
		$oItopConfig = utils::GetConfig();
		$oItopConfig->Set('email_transport', 'SMTP');
		$oItopConfig->Set('email_transport_smtp.host', '127.0.0.1');
		$oItopConfig->Set('email_transport_smtp.port', '1');

		$aResult = SensitiveConfigAdminNotifier::NotifyConfigurationWarnings($oConfig, $oConfig->GetSensitiveConfigStore(), 'production');

		$this->assertSame(SensitiveConfigAdminNotifier::OUTCOME_FAILED, $aResult['outcome']);
		$this->assertNotEmpty($aResult['issues']);
	}

	/** Config with db_pwd still in the file and authent-ldap.default_pwd declassified but still in the store */
	private function LoadConfigWithWarnings(string $sLocal): Config
	{
		$sConfig = $this->WriteConfigFile(['encryption_key' => 'key', 'db_pwd' => 'WITNESS_FILE']);
		$oStore = $this->CreateStore("encryption_key: key\nauthent-ldap.default_pwd: WITNESS_LDAP\n", $sLocal);

		return new Config($sConfig, true, $oStore);
	}
}
