<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Core\Config\Sensitive;

use Dict;
use EMail;
use ExceptionLog;
use SetupUtils;
use Throwable;
use utils;

/**
 * Sends the instructions about the sensitive configuration file to the system administrator, at the end of the setup or on request from
 * the general configuration editor (N°10293).
 * The message holds locations and parameter NAMES only, never values.
 *
 * @since 3.2.5 N°10293
 */
final class SensitiveConfigAdminNotifier
{
	/**
	 * @param string[] $aRecipients
	 * @param string $sStoreFile full path of the sensitive configuration file
	 * @param string $sLocalFile full path of the file holding the location of the sensitive configuration file
	 * @param string[] $aParameterNames
	 *
	 * @return string[] problems met while sending, empty if the email has been sent
	 */
	public static function Notify(array $aRecipients, string $sStoreFile, string $sLocalFile, array $aParameterNames): array
	{
		return self::Send($aRecipients, static fn (): array => [
			Dict::Format('Setup:SensitiveConfig:Mail:Subject', ITOP_APPLICATION),
			Dict::Format(
				'Setup:SensitiveConfig:Mail:Body',
				ITOP_APPLICATION,
				$sStoreFile,
				$sLocalFile,
				implode(', ', $aParameterNames),
				SensitiveConfigDiagnostic::GetRemediationCommand($sStoreFile),
				SetupUtils::GetSensitiveConfigDocumentationUrl()
			),
		]);
	}

	/**
	 * @param string[] $aRecipients
	 * @param callable(): array{0: string, 1: string} $fBuildMessage called once the setup dictionaries are loaded, returns the subject and the plain text body
	 *
	 * @return string[] problems met while sending, empty if the email has been sent
	 */
	private static function Send(array $aRecipients, callable $fBuildMessage): array
	{
		if ($aRecipients === []) {
			return [];
		}

		try {
			require_once APPROOT.'core/email.class.inc.php';
			require_once APPROOT.'setup/setuputils.class.inc.php';
			SetupUtils::LoadSetupDictionaryEntries();

			[$sSubject, $sBody] = $fBuildMessage();
			$sFrom = (string)utils::GetConfig()->Get('email_default_sender_address');
			$oEmail = new EMail();
			$oEmail->SetRecipientTO(implode(',', $aRecipients));
			$oEmail->SetRecipientFrom($sFrom !== '' ? $sFrom : reset($aRecipients));
			$oEmail->SetSubject($sSubject);
			$oEmail->SetBody($sBody, 'text/plain');
			$aIssues = [];
			$oEmail->Send($aIssues, true);

			return $aIssues;
		} catch (Throwable $e) {
			ExceptionLog::LogException($e);

			return [$e->getMessage()];
		}
	}
}
