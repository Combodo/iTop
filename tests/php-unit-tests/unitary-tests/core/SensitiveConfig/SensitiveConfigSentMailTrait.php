<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Core\SensitiveConfig;

use utils;

/**
 * N°10293: send the emails to the mail log (LogFile transport) and read what has been sent during the test.
 * Call {@see RedirectEmailsToTheMailLog()} in setUp() and {@see RestoreEmailConfiguration()} in tearDown().
 *
 * @since 3.2.5 N°10293
 */
trait SensitiveConfigSentMailTrait
{
	/** @var array<string, mixed> */
	private array $aOriginalEmailConfig = [];
	private string $sMailLog = '';
	private int $iMailLogSize = 0;
	private bool $bMailLogExisted = false;

	/** @since 3.2.5 N°10293 */
	protected function RedirectEmailsToTheMailLog(): void
	{
		$oConfig = utils::GetConfig();
		foreach (['email_transport', 'email_transport_smtp.host', 'email_transport_smtp.port', 'email_default_sender_address'] as $sParam) {
			$this->aOriginalEmailConfig[$sParam] = $oConfig->Get($sParam);
		}
		$oConfig->Set('email_transport', 'LogFile');

		$this->sMailLog = APPROOT.'log/mail.log';
		clearstatcache(true, $this->sMailLog);
		$this->bMailLogExisted = is_file($this->sMailLog);
		$this->iMailLogSize = $this->bMailLogExisted ? (int)filesize($this->sMailLog) : 0;
	}

	/** @since 3.2.5 N°10293 */
	protected function RestoreEmailConfiguration(): void
	{
		$oConfig = utils::GetConfig();
		foreach ($this->aOriginalEmailConfig as $sParam => $value) {
			$oConfig->Set($sParam, $value);
		}
		$this->aOriginalEmailConfig = [];

		// Leave the mail log of the instance as it was before the test
		if ($this->sMailLog !== '' && is_file($this->sMailLog)) {
			if ($this->bMailLogExisted) {
				$hLog = fopen($this->sMailLog, 'r+');
				ftruncate($hLog, $this->iMailLogSize);
				fclose($hLog);
			} else {
				unlink($this->sMailLog);
			}
		}
	}

	/**
	 * @return string headers and decoded body of what has been written in the mail log since RedirectEmailsToTheMailLog()
	 * @since 3.2.5 N°10293
	 */
	protected function GetSentMail(): string
	{
		clearstatcache(true, $this->sMailLog);
		if (!is_file($this->sMailLog)) {
			return '';
		}

		$sMail = (string)substr((string)file_get_contents($this->sMailLog), $this->iMailLogSize);
		$aParts = explode("\r\n\r\n", $sMail, 2);
		if (count($aParts) < 2) {
			return $sMail;
		}
		$sBody = (stripos($aParts[0], 'Content-Transfer-Encoding: base64') !== false)
			? (string)base64_decode($aParts[1])
			: quoted_printable_decode($aParts[1]);

		return $aParts[0]."\n\n".$sBody;
	}
}
