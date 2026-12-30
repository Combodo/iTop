<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Core\Config\Sensitive;

use ConfigException;
use utils;

/**
 * Classification of sensitive parameters (N°10293).
 *
 * Effective set = baseline (coded, never editable from the UI) ∪ additions (.local) − removals (.local).
 * A removal always wins over an addition, and the parameters of {@see NEVER_SENSITIVE} are never part of the effective set.
 * The .local file also holds the root directory of the sensitive store ({@see CONFIG_PATH_KEY}).
 *
 * @since 3.2.5 N°10293
 */
final class SensitiveParameters
{
	/**
	 * Legacy settings (not declared in Config::$m_aSettings) that can be classified as sensitive.
	 * true: sensitive by default and mandatory in the sensitive store; false: sensitive only when the system administrator asks for it,
	 * and the default value is used when absent from the store.
	 */
	public const LEGACY_SETTINGS = [
		'encryption_key' => true,
		'allowed_login_types' => false,
	];
	/**
	 * Parameters that can never be classified as sensitive, whatever the .local file contains. None of them is a secret.
	 * - access_mode: iTop, the setup or an extension changes it while running (read-only mode during the setup and the restore of a backup),
	 *   which is refused (or overwritten by the value of the sensitive store) for a sensitive parameter.
	 * - The other ones are legacy settings, not declared in Config::$m_aSettings, that cannot be routed to the sensitive store
	 *   (see {@see LEGACY_SETTINGS} for the legacy settings that can be classified).
	 */
	public const NEVER_SENSITIVE = [
		'access_mode',
		'csv_import_charsets',
		'default_language',
		'encryption_library',
		'fast_reload_interval',
		'log_global',
		'log_issue',
		'log_notification',
		'log_web_service',
		'max_display_limit',
		'min_display_limit',
		'password_hash_algo',
		'secure_connection_required',
		'standard_reload_interval',
	];
	public const LOCAL_FILE_NAME = 'sensitive.parameters.env.local';
	public const MATERIALIZED_FILE_NAME = 'sensitive.parameters.env';
	/**
	 * Key of the module declaration (module.<name>.php) of the sensitive settings, next to 'settings':
	 * 'settings_definitions' => ['<setting>' => ['sensitive' => true]]. Older versions of iTop ignore it.
	 */
	public const MODULE_DECLARATION_KEY = 'settings_definitions';
	/** "<parameter>" or "<module>.<setting>" */
	public const ID_PATTERN = '/^[A-Za-z0-9_][A-Za-z0-9_.\-]*$/D';
	public const MATERIALIZED_HEADER = '# GENERATED FILE - DO NOT EDIT - overrides go to '.self::LOCAL_FILE_NAME;
	/** Root directory of the sensitive store, only read from the .local file, as "ITOP_SENSITIVE_CONFIG_PATH=/absolute/path" */
	public const CONFIG_PATH_KEY = 'ITOP_SENSITIVE_CONFIG_PATH';

	/**
	 * @return bool true for a legacy setting (not declared in Config::$m_aSettings) that can be classified as sensitive
	 * @since 3.2.5 N°10293
	 */
	public static function IsLegacySetting(string $sId): bool
	{
		return array_key_exists($sId, self::LEGACY_SETTINGS);
	}

	/**
	 * @return bool true for a legacy setting that is sensitive by default and must be in the sensitive store
	 * @since 3.2.5 N°10293
	 */
	public static function IsMandatoryLegacySetting(string $sId): bool
	{
		return (self::LEGACY_SETTINGS[$sId] ?? false) === true;
	}

	/** @var string[] */
	private array $aBaseline;
	/** @var string[] */
	private array $aAdded = [];
	/** @var string[] */
	private array $aRemoved = [];
	/** @var string[] */
	private array $aRefused = [];
	/** @var array<int, string> line number => raw line */
	private array $aInvalidLines = [];
	private ?string $sConfigPath = null;

	/**
	 * @param string[] $aSensitiveKeys keys of Config::$m_aSettings flagged as sensitive, and settings declared as sensitive by the modules ({@see \Config::GetSensitiveBaselineKeys()})
	 * @param string|null $sLocalContent content of the .local override file (null = no file)
	 */
	public function __construct(array $aSensitiveKeys, ?string $sLocalContent = null)
	{
		$aBaseline = array_diff(array_unique(array_merge($aSensitiveKeys, array_keys(array_filter(self::LEGACY_SETTINGS)))), self::NEVER_SENSITIVE);
		sort($aBaseline);
		$this->aBaseline = $aBaseline;
		if ($sLocalContent !== null) {
			$this->ParseLocalContent($sLocalContent);
		}
	}

	/**
	 * @param string[] $aCoreSensitiveKeys
	 */
	public static function FromLocalFile(array $aCoreSensitiveKeys, ?string $sLocalFile = null): self
	{
		$sLocalFile ??= self::GetDefaultLocalFilePath();
		$sContent = (is_file($sLocalFile) && is_readable($sLocalFile)) ? file_get_contents($sLocalFile) : null;

		return new self($aCoreSensitiveKeys, $sContent === false ? null : $sContent);
	}

	public static function GetDefaultLocalFilePath(): string
	{
		return APPROOT.'data/'.self::LOCAL_FILE_NAME;
	}

	public static function GetDefaultMaterializedFilePath(): string
	{
		return APPROOT.'data/'.self::MATERIALIZED_FILE_NAME;
	}

	/**
	 * @param string|null $sLocalFile classification overrides file, null for the default one
	 *
	 * @return string materialized file stored next to the classification overrides file
	 */
	public static function GetMaterializedFilePathFor(?string $sLocalFile): string
	{
		return ($sLocalFile === null) ? self::GetDefaultMaterializedFilePath() : dirname($sLocalFile).'/'.self::MATERIALIZED_FILE_NAME;
	}

	/**
	 * Sensitive settings declared by a module in its module.<name>.php: 'settings_definitions' => ['<setting>' => ['sensitive' => true]]
	 * A setting is sensitive as a whole: the keys inside its value cannot be declared.
	 *
	 * @param string $sModuleName name of the module, without version
	 * @param array<string, mixed> $aModuleInfo arguments given to the module declaration
	 *
	 * @return string[] sorted identifiers, as "<module>.<setting>"
	 */
	public static function ExtractModuleDeclaredKeys(string $sModuleName, array $aModuleInfo): array
	{
		$aKeys = array_keys(array_filter(self::GetDeclaredSettings($sModuleName, $aModuleInfo), fn (array $aDefinition): bool => ($aDefinition['sensitive'] ?? false) === true));
		sort($aKeys);

		return $aKeys;
	}

	/**
	 * Default values of the settings of a module: the 'default' given in 'settings_definitions', otherwise the value of 'settings'.
	 * Both may be declared, as older versions of iTop only read 'settings'. A null 'default' means that there is none.
	 *
	 * @param string $sModuleName name of the module, without version
	 * @param array<string, mixed> $aModuleInfo arguments given to the module declaration
	 *
	 * @return array<int|string, mixed> by setting name. An array is a whole value: the two declarations are not merged
	 */
	public static function ExtractModuleDefaultValues(string $sModuleName, array $aModuleInfo): array
	{
		$aValues = is_array($aModuleInfo['settings'] ?? null) ? $aModuleInfo['settings'] : [];
		foreach (self::GetDeclaredSettings($sModuleName, $aModuleInfo) as $sId => $aDefinition) {
			if (isset($aDefinition['default'])) {
				$aValues[substr($sId, strlen($sModuleName) + 1)] = $aDefinition['default'];
			}
		}

		return $aValues;
	}

	/**
	 * @param array<string, mixed> $aModuleInfo arguments given to the module declaration
	 *
	 * @return array<string, array<int|string, mixed>> definitions as declared, by identifier "<module>.<setting>"
	 */
	private static function GetDeclaredSettings(string $sModuleName, array $aModuleInfo): array
	{
		$aDeclared = $aModuleInfo[self::MODULE_DECLARATION_KEY] ?? null;
		if (!is_array($aDeclared) || str_contains($sModuleName, '.')) {
			return [];
		}

		$aSettings = [];
		foreach ($aDeclared as $sSetting => $aDefinition) {
			$sId = $sModuleName.'.'.$sSetting;
			if (is_string($sSetting) && is_array($aDefinition) && preg_match(self::ID_PATTERN, $sId)) {
				$aSettings[$sId] = $aDefinition;
			}
		}

		return $aSettings;
	}

	private function ParseLocalContent(string $sContent): void
	{
		foreach (preg_split('/\R/', $sContent) as $iIndex => $sRawLine) {
			$sLine = trim($sRawLine);
			if ($sLine === '' || str_starts_with($sLine, '#')) {
				continue;
			}
			$bRemove = false;
			if (preg_match('/^'.self::CONFIG_PATH_KEY.'\s*=(.*)$/D', $sLine, $aMatches)) {
				$this->sConfigPath = trim(trim($aMatches[1]), '"\'');
				continue;
			}
			if ($sLine[0] === '+' || $sLine[0] === '-') {
				$bRemove = ($sLine[0] === '-');
				$sLine = substr($sLine, 1);
			}
			if (!preg_match(self::ID_PATTERN, $sLine)) {
				$this->aInvalidLines[$iIndex + 1] = $sRawLine;
				continue;
			}
			if ($bRemove) {
				$this->aRemoved[$sLine] = $sLine;
			} elseif (in_array($sLine, self::NEVER_SENSITIVE, true)) {
				$this->aRefused[$sLine] = $sLine;
			} else {
				$this->aAdded[$sLine] = $sLine;
			}
		}
		$this->aRemoved = array_values($this->aRemoved);
		$this->aAdded = array_values($this->aAdded);
		$this->aRefused = array_values($this->aRefused);
	}

	/**
	 * @return string URL of the documentation page about the sensitive configuration, for the current version of iTop
	 * @throws \ApplicationException if the version of iTop is invalid
	 * @since 3.2.5 N°10293
	 */
	public static function GetDocumentationUrl(): string
	{
		return 'https://www.itophub.io/wiki/page?id='.utils::GetItopVersionWikiSyntax().'%3Aadmin%3Asensitive_configuration';
	}

	/** @return string[] */
	public function GetBaseline(): array
	{
		return $this->aBaseline;
	}

	/** @return string[] identifiers added through .local, without the refused ones (see {@see GetRefused()}) */
	public function GetAdded(): array
	{
		return $this->aAdded;
	}

	/** @return string[] identifiers removed through .local (as written) */
	public function GetRemoved(): array
	{
		return $this->aRemoved;
	}

	/**
	 * @return string[] identifiers added through .local but ignored, as they are in {@see NEVER_SENSITIVE}
	 * @since 3.2.5 N°10293
	 */
	public function GetRefused(): array
	{
		return $this->aRefused;
	}

	/** @return array<int, string> line number => raw line */
	public function GetInvalidLines(): array
	{
		return $this->aInvalidLines;
	}

	/** @return string[] sorted effective set */
	public function GetEffective(): array
	{
		$aEffective = array_values(array_diff(array_unique(array_merge($this->aBaseline, $this->aAdded)), $this->aRemoved));
		sort($aEffective);

		return $aEffective;
	}

	/**
	 * @return string|null root directory of the sensitive store as written in the .local file, null if not defined there
	 */
	public function GetConfigPath(): ?string
	{
		return utils::IsNullOrEmptyString($this->sConfigPath) ? null : $this->sConfigPath;
	}

	/**
	 * Create or update the .local file with the location of the sensitive store.
	 * The other lines of an existing file (additions and removals of sensitive parameters) are kept.
	 *
	 * @param string|null $sConfigPath root directory of the sensitive store, null to use the default one (the key is then removed)
	 *
	 * @throws \ConfigException if the file cannot be written
	 */
	public static function WriteLocalFile(?string $sConfigPath, ?string $sLocalFile = null): void
	{
		$sLocalFile ??= self::GetDefaultLocalFilePath();
		$aLines = [];
		if (is_file($sLocalFile) && is_readable($sLocalFile)) {
			foreach (preg_split('/\R/', (string)file_get_contents($sLocalFile)) as $sLine) {
				if (!preg_match('/^\s*'.self::CONFIG_PATH_KEY.'\s*=/', $sLine)) {
					$aLines[] = $sLine;
				}
			}
		}
		while ($aLines !== [] && trim(end($aLines)) === '') {
			array_pop($aLines);
		}
		if (!utils::IsNullOrEmptyString((string)$sConfigPath)) {
			$aLines[] = self::CONFIG_PATH_KEY.'='.$sConfigPath;
		}
		if ($aLines === [] && !is_file($sLocalFile)) {
			return;
		}
		if (@file_put_contents($sLocalFile, implode("\n", $aLines)."\n", LOCK_EX) === false) {
			throw new ConfigException('Could not write '.self::LOCAL_FILE_NAME);
		}
	}

	/**
	 * Content of the .local file once parameters are added to, or removed from, the sensitive parameters.
	 * The file stays minimal: an addition cancels the matching removal and is only written when the parameter is not in the baseline,
	 * a removal cancels the matching addition and is only written when the parameter is in the baseline. Other lines are kept as is.
	 *
	 * @param string|null $sLocalContent current content of the .local file (null = no file)
	 * @param string[] $aAdded parameters to classify as sensitive
	 * @param string[] $aRemoved parameters to declassify
	 *
	 * @return string new content of the .local file
	 * @throws \ConfigException if an identifier is invalid, both added and removed, or added while it can never be sensitive
	 */
	public function BuildLocalContent(?string $sLocalContent, array $aAdded, array $aRemoved): string
	{
		foreach (array_merge($aAdded, $aRemoved) as $sId) {
			if (!preg_match(self::ID_PATTERN, $sId)) {
				throw new ConfigException('Invalid parameter identifier', ['key' => $sId]);
			}
		}
		$aRefused = array_intersect($aAdded, self::NEVER_SENSITIVE);
		if ($aRefused !== []) {
			throw new ConfigException('This parameter cannot be classified as sensitive', ['key' => implode(', ', $aRefused)]);
		}
		$aBoth = array_intersect($aAdded, $aRemoved);
		if ($aBoth !== []) {
			throw new ConfigException('A parameter cannot be both added and removed', ['key' => implode(', ', $aBoth)]);
		}

		$aTouched = array_merge($aAdded, $aRemoved);
		$aLines = [];
		foreach (preg_split('/\R/', (string)$sLocalContent) as $sLine) {
			$sTrimmed = trim($sLine);
			$sId = ($sTrimmed !== '' && ($sTrimmed[0] === '+' || $sTrimmed[0] === '-')) ? substr($sTrimmed, 1) : $sTrimmed;
			if (in_array($sId, $aTouched, true)) {
				continue;
			}
			$aLines[] = $sLine;
		}
		while ($aLines !== [] && trim(end($aLines)) === '') {
			array_pop($aLines);
		}
		foreach ($aAdded as $sId) {
			if (!in_array($sId, $this->aBaseline, true)) {
				$aLines[] = '+'.$sId;
			}
		}
		foreach ($aRemoved as $sId) {
			if (in_array($sId, $this->aBaseline, true)) {
				$aLines[] = '-'.$sId;
			}
		}

		return ($aLines === []) ? '' : implode("\n", $aLines)."\n";
	}

	/**
	 * Content of the .local file without the lines that have no effect, the effective set stays the same:
	 * invalid lines, additions of parameters that can never be sensitive, already sensitive by default or removed by another line,
	 * removals of parameters that are not sensitive by default, and duplicates. The additions written without a sign get their "+".
	 * Other lines (comments, location of the store...) are kept as is.
	 *
	 * @param string|null $sLocalContent current content of the .local file (null = no file)
	 *
	 * @return array{content: string, removed: array<int, array{line: int, id: string, reason: string}>, normalized: array<int, array{line: int, id: string}>}
	 *     new content, the lines dropped (reason: invalid, never_sensitive, already_sensitive, overridden, not_sensitive or duplicate;
	 *     id is empty for an invalid line) and the lines that got a "+"
	 * @since 3.2.5 N°10293
	 */
	public function CleanLocalContent(?string $sLocalContent): array
	{
		$aLines = preg_split('/\R/', (string)$sLocalContent);
		$aRemovals = [];
		foreach ($aLines as $sRawLine) {
			$sLine = trim($sRawLine);
			if ($sLine !== '' && $sLine[0] === '-' && preg_match(self::ID_PATTERN, substr($sLine, 1))) {
				$aRemovals[substr($sLine, 1)] = true;
			}
		}

		$aKept = [];
		$aDropped = [];
		$aNormalized = [];
		$aSeen = [];
		foreach ($aLines as $iIndex => $sRawLine) {
			$sLine = trim($sRawLine);
			if ($sLine === '' || str_starts_with($sLine, '#') || preg_match('/^'.self::CONFIG_PATH_KEY.'\s*=/', $sLine)) {
				$aKept[] = $sRawLine;
				continue;
			}
			$bRemoval = ($sLine[0] === '-');
			$sId = ($sLine[0] === '+' || $bRemoval) ? substr($sLine, 1) : $sLine;
			$sReason = null;
			if (!preg_match(self::ID_PATTERN, $sId)) {
				$sReason = 'invalid';
				$sId = '';
			} elseif (isset($aSeen[($bRemoval ? '-' : '+').$sId])) {
				$sReason = 'duplicate';
			} elseif ($bRemoval) {
				$sReason = in_array($sId, $this->aBaseline, true) ? null : 'not_sensitive';
			} elseif (in_array($sId, self::NEVER_SENSITIVE, true)) {
				$sReason = 'never_sensitive';
			} elseif (isset($aRemovals[$sId])) {
				$sReason = 'overridden';
			} elseif (in_array($sId, $this->aBaseline, true)) {
				$sReason = 'already_sensitive';
			}
			if ($sReason === null) {
				$aSeen[($bRemoval ? '-' : '+').$sId] = true;
				if ($sLine[0] !== '+' && !$bRemoval) {
					$aNormalized[] = ['line' => $iIndex + 1, 'id' => $sId];
					$sRawLine = '+'.$sId;
				}
				$aKept[] = $sRawLine;
			} else {
				$aDropped[] = ['line' => $iIndex + 1, 'id' => $sId, 'reason' => $sReason];
			}
		}
		while ($aKept !== [] && trim(end($aKept)) === '') {
			array_pop($aKept);
		}

		return ['content' => ($aKept === []) ? '' : implode("\n", $aKept)."\n", 'removed' => $aDropped, 'normalized' => $aNormalized];
	}

	/**
	 * Read the baseline listed by the last setup in the materialized file.
	 *
	 * @param string|null $sPath materialized file, data/sensitive.parameters.env by default
	 *
	 * @return string[]|null sorted names, null if there is no readable file (first setup)
	 */
	public static function ReadMaterializedBaseline(?string $sPath = null): ?array
	{
		$sPath ??= self::GetDefaultMaterializedFilePath();
		if (!is_file($sPath) || !is_readable($sPath)) {
			return null;
		}
		$sContent = file_get_contents($sPath);
		if ($sContent === false) {
			return null;
		}
		$aNames = [];
		foreach (preg_split('/\R/', $sContent) as $sLine) {
			$sLine = trim($sLine);
			if (preg_match(self::ID_PATTERN, $sLine)) {
				$aNames[$sLine] = $sLine;
			}
		}
		sort($aNames);

		return array_values($aNames);
	}

	public function IsSensitive(string $sId): bool
	{
		return in_array($sId, $this->GetEffective(), true);
	}

	/**
	 * Regenerate the materialized file: the effective location of the sensitive store, whether or not it is set in the .local file,
	 * then the baseline list of sensitive parameters, the settings of the modules (including the ones declared by the installed modules)
	 * being at the end, after a comment. Only the ones declared by the modules are read back by iTop (see {@see \Config::GetModuleSensitiveKeys()}), the rest is informative.
	 *
	 * @param string|null $sStorePath sensitive store of the environment being set up (<root>/<environment>/<file>)
	 */
	public function WriteMaterializedFile(string $sPath, ?string $sStorePath = null): bool
	{
		$sContent = self::MATERIALIZED_HEADER."\n"
			.'# It lists the location of the sensitive configuration file ('.self::CONFIG_PATH_KEY.', default: conf/)'
			." and the baseline sensitive parameters, including the ones declared by the installed modules.\n";
		if ($sStorePath !== null) {
			$sContent .= self::CONFIG_PATH_KEY.'='.dirname($sStorePath, 2)."\n"
				."# Sensitive configuration file: $sStorePath\n";
		}
		// Same distinction as \Config::GetModuleSensitiveKeys(): a module setting is "<module>.<setting>" and not a core parameter
		$oDefinitions = new \Config(null, false);
		$aCoreKeys = [];
		$aModuleKeys = [];
		foreach ($this->aBaseline as $sId) {
			if (str_contains($sId, '.') && !$oDefinitions->IsProperty($sId)) {
				$aModuleKeys[] = $sId;
			} else {
				$aCoreKeys[] = $sId;
			}
		}
		$sContent .= implode("\n", $aCoreKeys)."\n";
		if ($aModuleKeys !== []) {
			$sContent .= "# Settings of the modules\n".implode("\n", $aModuleKeys)."\n";
		}

		return file_put_contents($sPath, $sContent, LOCK_EX) !== false;
	}
}
