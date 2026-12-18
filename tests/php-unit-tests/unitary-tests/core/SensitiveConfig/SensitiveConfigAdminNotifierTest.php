<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Core\SensitiveConfig;

use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigAdminNotifier;
use Combodo\iTop\Test\UnitTest\ItopTestCase;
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

	public function testSendingFailureIsReturnedAndNeverThrown(): void
	{
		$oConfig = utils::GetConfig();
		$oConfig->Set('email_transport', 'SMTP');
		$oConfig->Set('email_transport_smtp.host', '127.0.0.1');
		$oConfig->Set('email_transport_smtp.port', '1');

		$aIssues = SensitiveConfigAdminNotifier::Notify(['sysadmin@example.com'], self::STORE_FILE, self::LOCAL_FILE, ['db_pwd']);

		$this->assertNotEmpty($aIssues);
	}

}
