<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Core\Config\Sensitive;

use Config;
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
	public const OUTCOME_SENT = 'sent';
	public const OUTCOME_NOTHING_TO_REPORT = 'nothing_to_report';
	public const OUTCOME_NO_RECIPIENT = 'no_recipient';
	public const OUTCOME_FAILED = 'failed';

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
	 * Tell the system administrator that the list of sensitive parameters has evolved since the previous setup.
	 * The message holds the whole list, the new parameters being highlighted. Names only, never values.
	 *
	 * @param string[] $aRecipients
	 * @param string[] $aAllNames effective sensitive parameters
	 * @param string[] $aNewNames parameters added since the previous setup
	 * @param string[] $aRemovedNames parameters no longer sensitive by default since the previous setup
	 *
	 * @return string[] problems met while sending, empty if the email has been sent
	 */
	public static function NotifyListChanged(array $aRecipients, string $sStoreFile, string $sLocalFile, array $aAllNames, array $aNewNames, array $aRemovedNames): array
	{
		return self::Send($aRecipients, static function () use ($sStoreFile, $sLocalFile, $aAllNames, $aNewNames, $aRemovedNames): array {
			$sMarker = '<== '.Dict::S('Setup:SensitiveConfig:ListChanged:Mail:New');
			$aLines = [];
			foreach ($aAllNames as $sName) {
				$aLines[] = '- '.$sName.(in_array($sName, $aNewNames, true) ? '  '.$sMarker : '');
			}
			$sRemoved = ($aRemovedNames === [])
				? ''
				: "\n".Dict::Format('Setup:SensitiveConfig:ListChanged:Mail:Removed', implode(', ', $aRemovedNames))."\n";

			return [
				Dict::Format('Setup:SensitiveConfig:ListChanged:Mail:Subject', ITOP_APPLICATION),
				Dict::Format(
					'Setup:SensitiveConfig:ListChanged:Mail:Body',
					ITOP_APPLICATION,
					$sStoreFile,
					$sLocalFile,
					$sMarker,
					implode("\n", $aLines),
					$sRemoved,
					SensitiveConfigDiagnostic::GetRemediationCommand($sStoreFile),
					SetupUtils::GetSensitiveConfigDocumentationUrl()
				),
			];
		});
	}

	/**
	 * Tell the system administrator about the sensitive parameters that the general configuration editor warns about: the ones still defined
	 * in the configuration file, and the ones declassified but still present in the sensitive configuration file.
	 * The recipients are the ones recorded for the setup. Names only, never values.
	 *
	 * @param \Config $oConfig configuration bound to the sensitive configuration file of the environment
	 *
	 * @return array{outcome: string, issues: string[]} one of the OUTCOME_* constants, and the problems met while sending
	 */
	public static function NotifyConfigurationWarnings(Config $oConfig, SensitiveConfigStore $oStore, string $sEnvironment): array
	{
		$aInConfigFile = $oConfig->GetShadowedSensitiveKeys();
		$aDeclassified = $oConfig->GetDeclassifiedKeysInSensitiveStore();
		if (($aInConfigFile === []) && ($aDeclassified === [])) {
			return ['outcome' => self::OUTCOME_NOTHING_TO_REPORT, 'issues' => []];
		}

		$aRecipients = SensitiveParameters::FromLocalFile($oConfig->GetCoreSensitiveKeys(), $oStore->GetLocalFilePath())->GetAdminEmails();
		if ($aRecipients === []) {
			return ['outcome' => self::OUTCOME_NO_RECIPIENT, 'issues' => []];
		}

		$aIssues = self::Send($aRecipients, static function () use ($oStore, $sEnvironment, $aInConfigFile, $aDeclassified): array {
			$aSections = [];
			if ($aInConfigFile !== []) {
				$aSections[] = Dict::Format('Setup:SensitiveConfig:Editor:Mail:InConfigFile', implode(', ', $aInConfigFile));
			}
			if ($aDeclassified !== []) {
				$aSections[] = Dict::Format('Setup:SensitiveConfig:Editor:Mail:Declassified', implode(', ', $aDeclassified));
			}

			return [
				Dict::Format('Setup:SensitiveConfig:Editor:Mail:Subject', ITOP_APPLICATION),
				Dict::Format(
					'Setup:SensitiveConfig:Editor:Mail:Body',
					ITOP_APPLICATION,
					$oStore->GetPath(),
					$oStore->GetLocalFilePath(),
					implode("\n\n", $aSections),
					'php setup/validate-sensitive-config.php --fix --env='.$sEnvironment,
					SetupUtils::GetSensitiveConfigDocumentationUrl()
				),
			];
		});

		return ['outcome' => ($aIssues === []) ? self::OUTCOME_SENT : self::OUTCOME_FAILED, 'issues' => $aIssues];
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
