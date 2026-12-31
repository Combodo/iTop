<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Core\Config\Sensitive;

use Config;
use ConfigException;
use Throwable;

/**
 * Consistency check between config-itop.php and the sensitive store (N°10293).
 * Read only. Findings and plan contain parameter NAMES only, never values.
 *
 * @since 3.2.5 N°10293
 */
final class SensitiveConfigDiagnostic
{
	public const SEVERITY_INFO = 'INFO';
	public const SEVERITY_WARNING = 'WARNING';
	public const SEVERITY_ERROR = 'ERROR';

	public const PLAN_MOVE = 'MOVE';
	public const PLAN_DEDUPE = 'DEDUPE';
	public const PLAN_CONFLICT = 'CONFLICT';

	private const PLACEHOLDER_PATTERN = '/%(env|server)\(\w+\)/';

	/** @var array<int, array{severity: string, code: string, key: string, message: string}> */
	private array $aFindings = [];
	/** @var array<int, array{action: string, key: string}> */
	private array $aPlan = [];
	private Config $oDefaults;

	public function __construct(
		private readonly string $sConfigFile,
		private readonly SensitiveConfigStore $oStore,
		private readonly ?string $sLocalFile = null,
		private readonly ?array $aEnv = null,
		private readonly ?string $sWebUser = null
	) {
	}

	/**
	 * @return array<int, array{severity: string, code: string, key: string, message: string}>
	 */
	public function Run(): array
	{
		$this->aFindings = [];
		$this->aPlan = [];

		[$aFileSettings, $aFileModuleSettings] = $this->ReadConfigFile();
		$this->oDefaults = $oDefaults = new Config(null, false);

		if (!$this->oStore->Exists()) {
			$this->Add(self::SEVERITY_ERROR, 'E_STORE_MISSING', '', 'Sensitive configuration file missing: '.$this->oStore->GetPath());
			$oParameters = new SensitiveParameters($oDefaults->GetSensitiveBaselineKeys($this->sLocalFile ?? $this->oStore->GetLocalFilePath()));
			foreach ($oParameters->GetBaseline() as $sId) {
				if ($this->IsInFile($sId, $aFileSettings, $aFileModuleSettings)) {
					$this->Add(self::SEVERITY_INFO, 'PLAINTEXT_SENSITIVE', $sId, 'Sensitive parameter still stored in the standard configuration file');
				}
			}

			return $this->aFindings;
		}

		$this->CheckPermissions();
		try {
			$aStoreRaw = $this->oStore->GetRawValues();
		} catch (ConfigException $e) {
			// The message holds the path and line number only (see SensitiveConfigStore)
			$this->Add(self::SEVERITY_ERROR, 'E_STORE_INVALID', '', $e->getMessage());

			return $this->aFindings;
		}

		$oParameters = $oDefaults->LoadSensitiveParameters($this->sLocalFile ?? $this->oStore->GetLocalFilePath());
		foreach ($oParameters->GetRemoved() as $sId) {
			$this->Add(self::SEVERITY_INFO, 'I_DECLASSIFIED', $sId, 'Parameter declassified through '.SensitiveParameters::LOCAL_FILE_NAME);
		}
		foreach ($oParameters->GetAdded() as $sId) {
			$this->Add(self::SEVERITY_INFO, 'I_CLASSIFIED', $sId, 'Parameter classified as sensitive through '.SensitiveParameters::LOCAL_FILE_NAME);
		}
		foreach ($oParameters->GetRefused() as $sId) {
			$this->Add(self::SEVERITY_WARNING, 'W_NEVER_SENSITIVE', $sId, 'Cannot be classified as sensitive: ignored in '.SensitiveParameters::LOCAL_FILE_NAME.', use --clean to remove the line');
		}
		foreach (array_keys($oParameters->GetInvalidLines()) as $iLine) {
			$this->Add(self::SEVERITY_WARNING, 'W_LOCAL_SYNTAX', 'line '.$iLine, 'Invalid line ignored in '.SensitiveParameters::LOCAL_FILE_NAME);
		}

		$aEffective = $oParameters->GetEffective();
		foreach ($aEffective as $sId) {
			$bInStore = array_key_exists($sId, $aStoreRaw);
			$bInFile = $this->IsInFile($sId, $aFileSettings, $aFileModuleSettings);
			if ($bInStore && $bInFile) {
				$bSame = ($aStoreRaw[$sId] === $this->GetFileValue($sId, $aFileSettings, $aFileModuleSettings));
				$this->Add(self::SEVERITY_WARNING, 'W_DUPLICATE', $sId, 'Defined in both files, the value of the standard configuration file is ignored');
				$this->aPlan[] = ['action' => $bSame ? self::PLAN_DEDUPE : self::PLAN_CONFLICT, 'key' => $sId, 'target' => 'yaml'];
			} elseif ($bInFile) {
				$this->Add(self::SEVERITY_WARNING, 'W_MISPLACED', $sId, 'Only defined in the standard configuration file: still read from it, to be moved to the sensitive configuration file');
				$this->aPlan[] = ['action' => self::PLAN_MOVE, 'key' => $sId, 'target' => 'yaml'];
			} elseif (!$bInStore) {
				$bIsCore = $oDefaults->IsProperty($sId);
				if (SensitiveParameters::IsMandatoryLegacySetting($sId) || ($bIsCore && $oDefaults->GetDefault($sId) === null)) {
					$this->Add(self::SEVERITY_ERROR, 'E_MISSING', $sId, 'Missing from the sensitive store and without usable default');
				}
			}
			if ($bInStore && $oDefaults->IsProperty($sId) && !$this->IsTypeCompatible($oDefaults->GetDescription($sId)['type'], $aStoreRaw[$sId])) {
				$this->Add(self::SEVERITY_WARNING, 'W_TYPE', $sId, 'Value type inconsistent with the declared type ('.$oDefaults->GetDescription($sId)['type'].')');
			}
		}

		$bPlaceholdersEnabled = $this->ArePlaceholdersEnabled();
		foreach ($aStoreRaw as $sId => $value) {
			$bKnown = $oDefaults->IsProperty($sId) || SensitiveParameters::IsLegacySetting($sId) || preg_match('/^[^.]+\.[^.].*$/', $sId);
			if (!$bKnown) {
				$this->Add(self::SEVERITY_WARNING, 'W_UNKNOWN', $sId, 'Unknown parameter (probable typo)');
			}
			if (!in_array($sId, $aEffective, true)) {
				$this->Add(self::SEVERITY_WARNING, 'W_ORPHAN', $sId, 'Not in the effective sensitive set: ignored');
				if ($bKnown) {
					// Not sensitive anymore (declassified): the value belongs to the standard configuration file
					if ($this->IsInFile($sId, $aFileSettings, $aFileModuleSettings)) {
						$bSame = ($value === $this->GetFileValue($sId, $aFileSettings, $aFileModuleSettings));
						$this->aPlan[] = ['action' => $bSame ? self::PLAN_DEDUPE : self::PLAN_CONFLICT, 'key' => $sId, 'target' => 'classic'];
					} else {
						$this->aPlan[] = ['action' => self::PLAN_MOVE, 'key' => $sId, 'target' => 'classic'];
					}
				}
			}
			if (!$bPlaceholdersEnabled && $this->ContainsPlaceholder($value)) {
				$this->Add(self::SEVERITY_WARNING, 'W_PLACEHOLDER_DISABLED', $sId, 'Placeholder found but ITOP_CONFIG_PLACEHOLDERS is not set in this context');
			}
		}

		return $this->aFindings;
	}

	/**
	 * Mandatory sensitive parameters (without usable default) defined neither in the config file nor in the sensitive store.
	 * Names only, never values.
	 *
	 * @return string[]
	 * @throws \ConfigException if the config file or the sensitive store cannot be read
	 */
	public function GetMissingMandatoryParameters(): array
	{
		[$aFileSettings, $aFileModuleSettings] = $this->ReadConfigFile();
		$this->oDefaults = $oDefaults = new Config(null, false);
		$oParameters = $oDefaults->LoadSensitiveParameters($this->sLocalFile ?? $this->oStore->GetLocalFilePath());
		$aStoreRaw = $this->oStore->GetRawValues();

		$aMissing = [];
		foreach ($oParameters->GetEffective() as $sId) {
			$bMandatory = SensitiveParameters::IsMandatoryLegacySetting($sId)
				|| ($oDefaults->IsProperty($sId) && $oDefaults->GetDefault($sId) === null);
			if ($bMandatory && !array_key_exists($sId, $aStoreRaw) && !$this->IsInFile($sId, $aFileSettings, $aFileModuleSettings)) {
				$aMissing[] = $sId;
			}
		}

		return $aMissing;
	}

	/**
	 * Effective sensitive parameters only defined in the config file while the sensitive store exists: they are still read from
	 * the config file, but must be moved to the sensitive store. Names only, never values.
	 *
	 * @return string[]
	 * @throws \ConfigException if the config file or the sensitive store cannot be read
	 */
	public function GetMisplacedParameters(): array
	{
		if (!$this->oStore->Exists()) {
			return [];
		}
		[$aFileSettings, $aFileModuleSettings] = $this->ReadConfigFile();
		$this->oDefaults = $oDefaults = new Config(null, false);
		$oParameters = $oDefaults->LoadSensitiveParameters($this->sLocalFile ?? $this->oStore->GetLocalFilePath());
		$aStoreRaw = $this->oStore->GetRawValues();

		$aMisplaced = [];
		foreach ($oParameters->GetEffective() as $sId) {
			if (!array_key_exists($sId, $aStoreRaw) && $this->IsInFile($sId, $aFileSettings, $aFileModuleSettings)) {
				$aMisplaced[] = $sId;
			}
		}

		return $aMisplaced;
	}

	/**
	 * @return array<int, array{action: string, key: string, target: string}> reconciliation plan (never applied by this class), the target being the file that keeps the value: 'yaml' (sensitive store) or 'classic' (standard configuration file)
	 */
	public function GetPlan(): array
	{
		return $this->aPlan;
	}

	public static function HasErrors(array $aFindings): bool
	{
		foreach ($aFindings as $aFinding) {
			if ($aFinding['severity'] === self::SEVERITY_ERROR) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Remediation commands for the store permissions, according to the OS
	 *
	 * @param string|null $sWebGroup group of the web server, a placeholder is displayed when it is unknown
	 */
	public static function GetRemediationCommand(string $sPath, string $sOsFamily = PHP_OS_FAMILY, ?string $sWebGroup = null): string
	{
		$sArg = escapeshellarg($sPath);
		if ($sOsFamily === 'Windows') {
			// Double quotes are not valid in a Windows path, and would end the quoting of the command
			$sPath = str_replace('"', '', $sPath);

			return 'icacls "'.$sPath.'" /inheritance:r /grant:r "SYSTEM:F" "Administrators:F" "IIS_IUSRS:R"';
		}

		return 'chown root:'.($sWebGroup === null ? '<web-server-group>' : escapeshellarg($sWebGroup))." $sArg && chmod 0440 $sArg";
	}

	/**
	 * On Linux, the sensitive store, and the classification overrides when they exist, must belong to root, have the group of the web server
	 * user, and be read-only for both (0440): the classification overrides locate the store and select the parameters that it protects
	 *
	 * @since 3.2.5 N°10293
	 */
	private function CheckPermissions(): void
	{
		$this->CheckFilePermissions($this->oStore->GetPath(), 'Sensitive store', '', self::SEVERITY_ERROR);
		$sLocalFile = $this->sLocalFile ?? $this->oStore->GetLocalFilePath();
		if (is_file($sLocalFile)) {
			$this->CheckFilePermissions($sLocalFile, SensitiveParameters::LOCAL_FILE_NAME, '_LOCAL', self::SEVERITY_WARNING);
		}
	}

	/**
	 * @param string $sCodeSuffix suffix of the finding codes, to tell the files apart
	 * @param string $sUnreadableSeverity severity when the current user cannot read the file
	 *
	 * @since 3.2.5 N°10293
	 */
	private function CheckFilePermissions(string $sPath, string $sLabel, string $sCodeSuffix, string $sUnreadableSeverity): void
	{
		if (!is_readable($sPath)) {
			$this->Add($sUnreadableSeverity, 'E_PERMS_UNREADABLE'.$sCodeSuffix, '', "$sLabel not readable by the current user (run this tool as the web server user or as root)".' - remediation: '.self::GetRemediationCommand($sPath));

			return;
		}
		if (PHP_OS_FAMILY === 'Windows') {
			if (is_writable($sPath)) {
				$this->Add(self::SEVERITY_WARNING, 'W_PERMS_WRITABLE'.$sCodeSuffix, '', "$sLabel writable by the current user - remediation: ".self::GetRemediationCommand($sPath));
			}

			return;
		}

		$aStat = stat($sPath);
		$sWebUser = $this->sWebUser ?? 'www-data';
		$aWebUser = function_exists('posix_getpwnam') ? posix_getpwnam($sWebUser) : false;
		if ($aStat === false || $aWebUser === false) {
			if (!in_array('W_PERMS_WEB_USER', array_column($this->aFindings, 'code'), true)) {
				$this->Add(self::SEVERITY_WARNING, 'W_PERMS_WEB_USER', '', "Cannot check the group of the sensitive files: unknown web server user '$sWebUser' (use --web-user)");
			}

			return;
		}
		$aGroup = function_exists('posix_getgrgid') ? posix_getgrgid($aWebUser['gid']) : false;
		$sWebGroup = ($aGroup === false) ? (string)$aWebUser['gid'] : $aGroup['name'];

		$aIssues = [];
		if ($aStat['uid'] !== 0) {
			$aIssues[] = 'owner must be root';
		}
		if ($aStat['gid'] !== $aWebUser['gid']) {
			$aIssues[] = "group must be $sWebGroup";
		}
		if (($aStat['mode'] & 0777) !== 0440) {
			$aIssues[] = 'mode must be 0440, read-only for the owner and the group';
		}
		if ($aIssues !== []) {
			$this->Add(self::SEVERITY_WARNING, 'W_PERMS'.$sCodeSuffix, '', "$sLabel: ".implode(', ', $aIssues).' - remediation: '.self::GetRemediationCommand($sPath, PHP_OS_FAMILY, $sWebGroup));
		}
	}

	/**
	 * @return array{0: array, 1: array} $MySettings and $MyModuleSettings of the config file (evaluated in isolation)
	 */
	private function ReadConfigFile(): array
	{
		if (!is_file($this->sConfigFile) || !is_readable($this->sConfigFile)) {
			throw new ConfigException('Could not read the configuration file', ['file' => $this->sConfigFile]);
		}
		$sFile = $this->sConfigFile;
		$fnRead = static function () use ($sFile): array {
			$MySettings = [];
			$MyModuleSettings = [];
			$MyModules = [];
			ob_start();
			try {
				include $sFile;
			} finally {
				ob_end_clean();
			}

			return [is_array($MySettings) ? $MySettings : [], is_array($MyModuleSettings) ? $MyModuleSettings : []];
		};
		try {
			return $fnRead();
		} catch (Throwable $e) {
			throw new ConfigException('Error in configuration file', ['file' => $this->sConfigFile, 'line' => $e->getLine()]);
		}
	}

	/**
	 * @return array{0: string, 1?: string, 2?: string}
	 */
	private function SplitId(string $sId): array
	{
		if ($this->oDefaults->IsProperty($sId) || SensitiveParameters::IsLegacySetting($sId) || !str_contains($sId, '.')) {
			return ['setting'];
		}
		[$sModule, $sProperty] = explode('.', $sId, 2);

		return ['module', $sModule, $sProperty];
	}

	private function IsInFile(string $sId, array $aFileSettings, array $aFileModuleSettings): bool
	{
		$aSplit = $this->SplitId($sId);
		if ($aSplit[0] === 'setting') {
			return array_key_exists($sId, $aFileSettings);
		}

		return isset($aFileModuleSettings[$aSplit[1]]) && is_array($aFileModuleSettings[$aSplit[1]]) && array_key_exists($aSplit[2], $aFileModuleSettings[$aSplit[1]]);
	}

	private function GetFileValue(string $sId, array $aFileSettings, array $aFileModuleSettings): mixed
	{
		$aSplit = $this->SplitId($sId);

		return ($aSplit[0] === 'setting') ? $aFileSettings[$sId] : $aFileModuleSettings[$aSplit[1]][$aSplit[2]];
	}

	private function IsTypeCompatible(string $sType, mixed $value): bool
	{
		return match ($sType) {
			'array' => is_array($value),
			'string', 'integer', 'float', 'bool' => is_scalar($value) || $value === null,
			default => true,
		};
	}

	private function ContainsPlaceholder(mixed $value): bool
	{
		if (is_array($value)) {
			foreach ($value as $item) {
				if ($this->ContainsPlaceholder($item)) {
					return true;
				}
			}

			return false;
		}

		return is_string($value) && preg_match(self::PLACEHOLDER_PATTERN, $value) === 1;
	}

	private function ArePlaceholdersEnabled(): bool
	{
		if ($this->aEnv !== null) {
			return !empty($this->aEnv['ITOP_CONFIG_PLACEHOLDERS']);
		}

		return !empty(getenv('ITOP_CONFIG_PLACEHOLDERS')) || !empty($_ENV['ITOP_CONFIG_PLACEHOLDERS']) || !empty($_SERVER['ITOP_CONFIG_PLACEHOLDERS']);
	}

	private function Add(string $sSeverity, string $sCode, string $sKey, string $sMessage): void
	{
		$this->aFindings[] = ['severity' => $sSeverity, 'code' => $sCode, 'key' => $sKey, 'message' => $sMessage];
	}
}
