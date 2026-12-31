<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Core\Config\Sensitive;

use Config;
use ConfigException;

/**
 * Filesystem-only reconciliation. Plans expose names and fingerprints, never values.
 *
 * @since 3.2.5 N°10293
 */
final class SensitiveConfigReconciler
{
	/** @var array<int, array{action: string, key: string, target: string}> */
	private array $aPlan = [];
	/** @var array<string, array{classic: string, yaml: string}> */
	private array $aConflicts = [];
	/** @var string[] */
	private array $aErrors = [];
	/** @var array<string, mixed> */
	private array $aYamlValues;
	/** @var array<string, mixed> */
	private array $aClassicValues = [];
	private ClassicConfigFile $oClassic;
	/** Default configuration, holding the definitions of the parameters */
	private Config $oDefaults;
	private string $sOriginalClassic;
	private ?string $sOriginalYaml;
	private ?string $sOriginalLocal;
	/** Content of the .local file once the requested additions and removals are applied, null if there is none to apply */
	private ?string $sNewLocal = null;
	/** @var array<int, array{line: int, id: string, reason: string}> lines of the .local file dropped by the cleaning */
	private array $aCleanedLines = [];
	/** @var array<int, array{line: int, id: string}> lines of the .local file that get a "+" with the cleaning */
	private array $aNormalizedLines = [];

	/**
	 * @param string[] $aAddedParameters parameters to classify as sensitive, written in the .local file when the plan is applied
	 * @param string[] $aRemovedParameters parameters to declassify, written in the .local file when the plan is applied
	 * @param string|null $sModulesDir directory of the modules describing their settings, null for the environment of the configuration file
	 * @param bool $bCleanLocal true to drop the lines of the .local file that have no effect, when the plan is applied
	 */
	public function __construct(
		private readonly string $sConfigFile,
		private readonly SensitiveConfigStore $oStore,
		array $aAddedParameters = [],
		array $aRemovedParameters = [],
		private readonly ?string $sModulesDir = null,
		bool $bCleanLocal = false
	) {
		$this->sOriginalClassic = self::ReadFile($sConfigFile);
		$this->sOriginalYaml = is_file($oStore->GetPath()) ? self::ReadFile($oStore->GetPath()) : null;
		$this->sOriginalLocal = is_file($oStore->GetLocalFilePath()) ? self::ReadFile($oStore->GetLocalFilePath()) : null;
		$this->oClassic = new ClassicConfigFile($this->sOriginalClassic);
		$this->aYamlValues = $oStore->GetRawValues();
		$oDefaults = new Config(null, false);
		$this->oDefaults = $oDefaults;
		$aBaselineKeys = $oDefaults->GetSensitiveBaselineKeys($oStore->GetLocalFilePath());
		$oParameters = new SensitiveParameters($aBaselineKeys, $this->sOriginalLocal);
		$sLocalContent = $this->sOriginalLocal;
		if ($aAddedParameters !== [] || $aRemovedParameters !== []) {
			$sLocalContent = $oParameters->BuildLocalContent($this->sOriginalLocal, $aAddedParameters, $aRemovedParameters);
			if ($this->sOriginalLocal === null && $sLocalContent !== '') {
				// A new file always records the location of the sensitive configuration file, even when it is the default one
				$sLocalContent = SensitiveParameters::CONFIG_PATH_KEY.'='.dirname($oStore->GetPath(), 2)."\n".$sLocalContent;
			}
			// The plan is computed with the classification requested by the administrator
			$oParameters = new SensitiveParameters($aBaselineKeys, $sLocalContent);
			$this->sNewLocal = ($sLocalContent === (string)$this->sOriginalLocal) ? null : $sLocalContent;
		}
		if ($bCleanLocal && $sLocalContent !== null) {
			$aCleaned = $oParameters->CleanLocalContent($sLocalContent);
			$this->aCleanedLines = $aCleaned['removed'];
			$this->aNormalizedLines = $aCleaned['normalized'];
			$sLocalContent = $aCleaned['content'];
			// The effective classification does not change, invalid lines are the only ones that were reported as errors
			$oParameters = new SensitiveParameters($aBaselineKeys, $sLocalContent);
			$this->sNewLocal = ($sLocalContent === (string)$this->sOriginalLocal) ? null : $sLocalContent;
		}
		if ($oParameters->GetInvalidLines() !== []) {
			$this->aErrors[] = 'Invalid classification override lines require manual correction';
		}
		$aClassicKeys = $this->oClassic->GetKeys();
		$aDefaults = $oDefaults->ToArray();
		$aKnown = array_unique(array_merge(array_keys($aDefaults), $aClassicKeys, $oParameters->GetBaseline(), $oParameters->GetAdded()));
		foreach (array_unique(array_merge($oParameters->GetEffective(), array_keys($this->aYamlValues))) as $sId) {
			$bSensitive = $oParameters->IsSensitive($sId);
			$bClassic = in_array($sId, $aClassicKeys, true);
			$bYaml = array_key_exists($sId, $this->aYamlValues);
			if ($bSensitive && !$oDefaults->IsProperty($sId) && !SensitiveParameters::IsLegacySetting($sId)
				&& (!str_contains($sId, '.') || array_key_exists($sId, $aDefaults))) {
				$this->aErrors[] = 'Parameter cannot be routed to the sensitive store: '.$sId;
				continue;
			}
			// A module setting that is not sensitive anymore is no longer listed anywhere but in the sensitive configuration file
			$bStoredModuleSetting = $bYaml && !$bSensitive && !$oDefaults->IsProperty($sId) && preg_match('/^[^.]+\.[^.].*$/', $sId) === 1;
			if (!$oDefaults->IsProperty($sId) && !$bStoredModuleSetting && !in_array($sId, $aKnown, true)) {
				$this->aErrors[] = 'Unknown parameter requires manual correction: '.$sId;
				continue;
			}
			if (!$bClassic && !$bYaml) {
				if ($bSensitive && (SensitiveParameters::IsMandatoryLegacySetting($sId)
					|| ($oDefaults->IsProperty($sId) && $oDefaults->GetDefault($sId) === null))) {
					$this->aErrors[] = 'Missing parameter without usable default: '.$sId;
				}
				continue;
			}
			try {
				if ($bClassic) {
					$this->aClassicValues[$sId] = $this->oClassic->Get($sId);
				}
			} catch (ConfigException $e) {
				$this->aErrors[] = $e->getMessage();
				continue;
			}
			if ($bClassic && $bYaml && $this->aClassicValues[$sId] !== $this->aYamlValues[$sId]) {
				$this->aConflicts[$sId] = [
					'classic' => hash('sha256', serialize($this->aClassicValues[$sId])),
					'yaml' => hash('sha256', serialize($this->aYamlValues[$sId])),
				];
				continue;
			}
			$value = $bYaml ? $this->aYamlValues[$sId] : $this->aClassicValues[$sId];
			if ($bYaml && !$bSensitive && !$bClassic && is_string($value) && $value !== trim($value)
				&& ($oDefaults->IsProperty($sId) || SensitiveParameters::IsLegacySetting($sId))) {
				$this->aErrors[] = 'Moving this parameter to PHP would trim its value; manual correction required: '.$sId;
				continue;
			}
			if (!$bYaml && ($oDefaults->IsProperty($sId) || SensitiveParameters::IsLegacySetting($sId))) {
				// Match Config::Load()/Set() without resolving placeholders into stored values.
				$value = is_string($value) ? trim($value) : $value;
				if ($oDefaults->IsProperty($sId) && (!is_string($value) || !preg_match('/%(?:env|server)\(/', $value))) {
					$value = match ($oDefaults->GetDescription($sId)['type']) {
						'string' => is_scalar($value) ? (string)$value : $value,
						'integer' => is_scalar($value) ? (int)$value : $value,
						'float' => is_scalar($value) ? (float)$value : $value,
						'bool' => is_scalar($value) ? (bool)$value : $value,
						default => $value,
					};
				}
				$this->aClassicValues[$sId] = $value;
			}
			if (!$this->IsTypeCompatible($oDefaults, $sId, $value)) {
				$this->aErrors[] = 'Incorrect parameter type: '.$sId;
				continue;
			}
			if (($bSensitive && $bClassic) || (!$bSensitive && $bYaml)) {
				$this->aPlan[] = [
					'action' => ($bClassic && $bYaml) ? SensitiveConfigDiagnostic::PLAN_DEDUPE : SensitiveConfigDiagnostic::PLAN_MOVE,
					'key' => $sId,
					'target' => $bSensitive ? 'yaml' : 'classic',
				];
			}
		}
	}

	/** @return array<int, array{action: string, key: string, target: string}> */
	public function GetPlan(): array
	{
		return $this->aPlan;
	}

	/**
	 * @return bool true if applying the plan modifies the classification overrides (.local file)
	 */
	public function HasClassificationChanges(): bool
	{
		return $this->sNewLocal !== null;
	}

	/**
	 * @return array<int, array{line: int, id: string, reason: string}> lines of the .local file that the cleaning drops (see {@see SensitiveParameters::CleanLocalContent()})
	 * @since 3.2.5 N°10293
	 */
	public function GetCleanedLines(): array
	{
		return $this->aCleanedLines;
	}

	/**
	 * @return array<int, array{line: int, id: string}> lines of the .local file that the cleaning rewrites with a "+" (additions written without a sign)
	 * @since 3.2.5 N°10293
	 */
	public function GetNormalizedLines(): array
	{
		return $this->aNormalizedLines;
	}

	/** @return array<string, array{classic: string, yaml: string}> */
	public function GetConflicts(): array
	{
		return $this->aConflicts;
	}

	/** @return string[] */
	public function GetErrors(): array
	{
		return $this->aErrors;
	}

	private function IsTypeCompatible(Config $oDefaults, string $sId, mixed $value): bool
	{
		if (SensitiveParameters::IsLegacySetting($sId)) {
			return is_string($value) && $value !== '';
		}
		if (!$oDefaults->IsProperty($sId)) {
			return true;
		}
		if (is_string($value) && preg_match('/%(?:env|server)\(/', $value)) {
			return true; // Preserve placeholders without resolving or materializing their values.
		}

		return match ($oDefaults->GetDescription($sId)['type']) {
			'array' => is_array($value),
			'string' => is_scalar($value),
			'integer' => is_int($value) || (is_string($value) && preg_match('/^[+-]?\d+$/D', $value)),
			'float' => is_int($value) || is_float($value) || (is_string($value) && is_numeric($value)),
			'bool' => is_bool($value) || in_array($value, [0, 1, '0', '1'], true),
			default => false,
		};
	}

	/**
	 * Back up both files before replacing either (unless told otherwise). Refuse changed inputs and unresolved conflicts.
	 * Backups are created in the given directory, by default in the directory of the sensitive configuration file, whatever the location of the original.
	 * The sensitive configuration file is rewritten with the description, type and default value of each known parameter as comments.
	 *
	 * @param string $sConfirmation must be 'APPLY'
	 * @param bool $bBackup false to replace the files without creating timestamped backups
	 * @param string|null $sBackupDir existing directory of the backups, null for the directory of the sensitive configuration file
	 *
	 * @return string[] paths of timestamped backups, empty without backup
	 * @since 3.2.5 N°10293
	 */
	public function Apply(string $sConfirmation, bool $bBackup = true, ?string $sBackupDir = null): array
	{
		if (PHP_SAPI !== 'cli' || $sConfirmation !== 'APPLY') {
			throw new ConfigException('Filesystem reconciliation requires explicit APPLY confirmation');
		}
		if ($this->aConflicts !== [] || $this->aErrors !== []) {
			throw new ConfigException('Resolve conflicts and errors before applying the reconciliation plan');
		}
		$sYamlPath = $this->oStore->GetPath();
		$this->AssertUnchanged();
		if (!is_dir(dirname($sYamlPath)) || !is_writable(dirname($sYamlPath)) || !is_writable(dirname($this->sConfigFile))) {
			throw new ConfigException('Configuration directories must exist and be writable by the system administrator');
		}

		// Prepare additions to PHP before removing their only copy from YAML.
		$bClassicAdditions = false;
		foreach ($this->aPlan as $aStep) {
			if ($aStep['target'] === 'classic' && $aStep['action'] === SensitiveConfigDiagnostic::PLAN_MOVE) {
				$this->oClassic->Set($aStep['key'], $this->aYamlValues[$aStep['key']]);
				$bClassicAdditions = true;
			}
		}
		$sIntermediateClassic = $bClassicAdditions ? $this->oClassic->Render() : null;
		foreach ($this->aPlan as $aStep) {
			$sId = $aStep['key'];
			if ($aStep['target'] === 'yaml') {
				if (!array_key_exists($sId, $this->aYamlValues)) {
					$this->aYamlValues[$sId] = $this->aClassicValues[$sId];
				}
				$this->oClassic->Remove($sId);
			} else {
				unset($this->aYamlValues[$sId]);
			}
		}
		$sEnv = SensitiveConfigStore::GetEnvironmentFromConfigFile($this->sConfigFile);
		$sModulesDir = $this->sModulesDir ?? (($sEnv === null) ? null : APPROOT.'env-'.$sEnv);
		$aModuleComments = array_merge(
			SensitiveConfigStore::ExtractModuleComments((string)$this->sOriginalYaml, array_keys($this->aYamlValues)),
			($sModulesDir === null) ? [] : SensitiveConfigStore::RenderDefinitions(ModuleDefinitionsReader::ReadDirectory($sModulesDir))
		);
		$sYaml = "# Sensitive configuration of iTop, managed by the system administrator.\n"
			."# Values support the %env(VAR)% and %server(VAR)% placeholders.\n"
			."# Each parameter is preceded by its description, type and default value, when they are known.\n\n"
			.SensitiveConfigStore::RenderValues($this->aYamlValues, $this->oDefaults, $aModuleComments);
		$sClassic = $this->oClassic->Render();
		$this->AssertUnchanged();

		$aBackups = [];
		$sSuffix = '.backup-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));
		$sLocalPath = $this->oStore->GetLocalFilePath();
		$aToBackup = [$this->sConfigFile => $this->sOriginalClassic, $sYamlPath => $this->sOriginalYaml];
		if ($this->sNewLocal !== null) {
			$aToBackup[$sLocalPath] = $this->sOriginalLocal;
		}
		// By default, every backup goes next to the sensitive values, whatever the location of the original: the configuration file backup holds them as well
		$sBackupDir ??= dirname($sYamlPath);
		foreach ($aToBackup as $sPath => $sContent) {
			if ($bBackup && $sContent !== null) {
				$sBackup = $sBackupDir.'/'.basename($sPath).$sSuffix;
				self::WritePrivateFile($sBackup, $sContent);
				$aBackups[] = $sBackup;
			}
		}
		if ($this->sNewLocal !== null) {
			// First, so that an interruption leaves parameters to move rather than parameters stored in the wrong place. Written in place to keep the ownership and permissions
			$bNew = !is_file($sLocalPath);
			if (@file_put_contents($sLocalPath, $this->sNewLocal, LOCK_EX) === false) {
				throw new ConfigException('Could not write the classification overrides file', ['file' => $sLocalPath]);
			}
			if ($bNew) {
				@chmod($sLocalPath, 0644);
			}
		}
		if ($sIntermediateClassic !== null) {
			self::ReplaceFile($this->sConfigFile, $sIntermediateClassic);
		}
		// YAML first for values moving out of PHP: interruptions leave duplicates, not missing values.
		self::ReplaceFile($sYamlPath, $sYaml, false);
		if ($sClassic !== ($sIntermediateClassic ?? $this->sOriginalClassic)) {
			self::ReplaceFile($this->sConfigFile, $sClassic);
		}

		return $aBackups;
	}

	private function AssertUnchanged(): void
	{
		if (self::ReadFile($this->sConfigFile) !== $this->sOriginalClassic
			|| (is_file($this->oStore->GetPath()) ? self::ReadFile($this->oStore->GetPath()) : null) !== $this->sOriginalYaml
			|| (is_file($this->oStore->GetLocalFilePath()) ? self::ReadFile($this->oStore->GetLocalFilePath()) : null) !== $this->sOriginalLocal) {
			throw new ConfigException('Configuration or classification changed since the plan was computed');
		}
	}

	private static function ReadFile(string $sPath): string
	{
		$sContent = @file_get_contents($sPath);
		if ($sContent === false) {
			throw new ConfigException('Could not read configuration file', ['file' => $sPath]);
		}

		return $sContent;
	}

	/**
	 * Create a new file readable by its owner only
	 *
	 * @throws \ConfigException if the file already exists or cannot be written
	 * @since 3.2.5 N°10293
	 */
	public static function WritePrivateFile(string $sPath, string $sContent): void
	{
		$iUmask = umask(0077);
		try {
			$hFile = @fopen($sPath, 'x');
		} finally {
			umask($iUmask);
		}
		if ($hFile === false) {
			throw new ConfigException('Could not create private configuration file', ['file' => $sPath]);
		}
		try {
			if (PHP_OS_FAMILY === 'Windows') {
				self::RunCommand(['icacls', $sPath, '/inheritance:r', '/grant:r', '*S-1-5-18:(F)', '*S-1-5-32-544:(F)']);
			} elseif (!@chmod($sPath, 0600)) {
				throw new ConfigException('Could not restrict configuration file permissions', ['file' => $sPath]);
			}
			if (fwrite($hFile, $sContent) !== strlen($sContent)) {
				throw new ConfigException('Could not complete private configuration file', ['file' => $sPath]);
			}
		} finally {
			if (!fclose($hFile)) {
				throw new ConfigException('Could not close private configuration file', ['file' => $sPath]);
			}
		}
	}

	private static function ReplaceFile(string $sPath, string $sContent, bool $bPreserveAcl = true): void
	{
		if (is_link($sPath)) {
			$sResolved = realpath($sPath);
			if ($sResolved === false) {
				throw new ConfigException('Could not resolve configuration file alias', ['file' => $sPath]);
			}
			$sPath = $sResolved;
		}
		$sTemporary = dirname($sPath).'/.itop-config-'.bin2hex(random_bytes(8));
		try {
			self::WritePrivateFile($sTemporary, $sContent);
			if (is_file($sPath)) {
				if (PHP_OS_FAMILY === 'Windows' && $bPreserveAcl) {
					$sSource = "'".str_replace("'", "''", $sPath)."'";
					$sTarget = "'".str_replace("'", "''", $sTemporary)."'";
					self::RunCommand(['powershell.exe', '-NoProfile', '-NonInteractive', '-Command',
						'$ErrorActionPreference="Stop"; Set-Acl -LiteralPath '.$sTarget.' -AclObject (Get-Acl -LiteralPath '.$sSource.')']);
				} elseif (PHP_OS_FAMILY !== 'Windows') {
					$aStat = stat($sPath);
					if ($aStat === false || !@chown($sTemporary, $aStat['uid']) || !@chgrp($sTemporary, $aStat['gid'])) {
						throw new ConfigException('Could not preserve configuration ownership', ['file' => $sPath]);
					}
				}
				if (PHP_OS_FAMILY === 'Windows' && !@chmod($sPath, 0660)) {
					throw new ConfigException('Could not prepare configuration file replacement', ['file' => $sPath]);
				}
			}
			if (!@chmod($sTemporary, 0440) || !@rename($sTemporary, $sPath)) {
				if (PHP_OS_FAMILY === 'Windows' && is_file($sPath) && !@chmod($sPath, 0440)) {
					throw new ConfigException('Could not restore configuration file attributes', ['file' => $sPath]);
				}
				throw new ConfigException('Could not replace configuration file; restore from timestamped backups if needed', ['file' => $sPath]);
			}
		} finally {
			if (is_file($sTemporary) && !unlink($sTemporary)) {
				throw new ConfigException('Could not remove configuration temporary file', ['file' => $sTemporary]);
			}
		}
	}

	/**
	 * Apply file permissions when allowed, otherwise return exact remediation commands.
	 * They apply to the sensitive store and to the classification overrides when they exist: the latter locate the store and select
	 * the parameters that it protects.
	 *
	 * @return string[] unresolved permission issues
	 */
	public function FixPermissions(string $sWebUser): array
	{
		if (PHP_SAPI !== 'cli') {
			throw new ConfigException('Permission changes are available from the command line only');
		}
		$aIssues = $this->FixPathPermissions($this->oStore->GetPath(), $sWebUser);
		$sLocalPath = $this->oStore->GetLocalFilePath();
		if (is_file($sLocalPath)) {
			$aIssues = array_merge($aIssues, $this->FixPathPermissions($sLocalPath, $sWebUser));
		}

		return $aIssues;
	}

	/**
	 * @return string[] unresolved permission issues
	 * @since 3.2.5 N°10293
	 */
	private function FixPathPermissions(string $sPath, string $sWebUser): array
	{
		if (PHP_OS_FAMILY === 'Windows') {
			$sPathLiteral = "'".str_replace("'", "''", $sPath)."'";
			$sUserLiteral = "'".str_replace("'", "''", $sWebUser)."'";
			$sScript = '$ErrorActionPreference="Stop"; $acl=[System.Security.AccessControl.FileSecurity]::new();'
				.' $acl.SetAccessRuleProtection($true,$false);'
				.' $acl.SetOwner([System.Security.Principal.SecurityIdentifier]::new("S-1-5-32-544"));'
				.' foreach($sid in @("S-1-5-18","S-1-5-32-544")) {'
				.' $acl.AddAccessRule([System.Security.AccessControl.FileSystemAccessRule]::new([System.Security.Principal.SecurityIdentifier]::new($sid),"FullControl","Allow")); }'
				.' $acl.AddAccessRule([System.Security.AccessControl.FileSystemAccessRule]::new('.$sUserLiteral.',"Read","Allow"));'
				.' Set-Acl -LiteralPath '.$sPathLiteral.' -AclObject $acl;';
			$aCommand = ['powershell.exe', '-NoProfile', '-NonInteractive', '-Command', $sScript];
			try {
				self::RunCommand($aCommand);
			} catch (ConfigException $e) {
				return [$e->getMessage().'. Run as an OS administrator: '.implode(' ', array_map('escapeshellarg', $aCommand))];
			}

			return [];
		}
		$aUser = function_exists('posix_getpwnam') ? posix_getpwnam($sWebUser) : false;
		if ($aUser === false) {
			return ['Cannot determine the web server identity; specify --web-user'];
		}
		$sCommands = 'chown '.escapeshellarg('root:'.$aUser['gid']).' '.escapeshellarg($sPath).' && chmod 0440 '.escapeshellarg($sPath);
		if (function_exists('posix_geteuid') && posix_geteuid() === 0
			&& (!@chown($sPath, 0) || !@chgrp($sPath, $aUser['gid']) || !@chmod($sPath, 0440))) {
			return ['Could not apply file ownership and permissions. Run: '.$sCommands];
		}
		clearstatcache(true, $sPath);
		$aStat = stat($sPath);
		if ($aStat === false || ($aStat['mode'] & 0777) !== 0440 || $aStat['uid'] === $aUser['uid'] || $aStat['gid'] !== $aUser['gid']) {
			return ['File ownership and permissions require remediation. Run as root: '.$sCommands];
		}

		return [];
	}

	/** @param string[] $aCommand */
	private static function RunCommand(array $aCommand): void
	{
		$oProcess = proc_open($aCommand, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $aPipes);
		if (!is_resource($oProcess)) {
			throw new ConfigException('Could not start filesystem permission command');
		}
		stream_get_contents($aPipes[1]);
		stream_get_contents($aPipes[2]);
		fclose($aPipes[1]);
		fclose($aPipes[2]);
		if (proc_close($oProcess) !== 0) {
			throw new ConfigException('Filesystem permission command failed');
		}
	}
}
