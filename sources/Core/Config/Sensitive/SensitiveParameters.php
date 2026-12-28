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
 * A removal always wins over an addition.
 * The .local file also holds the root directory of the sensitive store ({@see CONFIG_PATH_KEY}).
 *
 * @since 3.2.5 N°10293
 */
final class SensitiveParameters
{
	/** Legacy settings (not declared in Config::$m_aSettings) classified as sensitive */
	public const LEGACY_BASELINE = ['encryption_key'];
	/** Module settings classified as sensitive, as "<module>.<property>" */
	public const MODULE_BASELINE = [
		'authent-ldap.default_pwd',
		'combodo-saml.x509cert',
		'combodo-saml.privatekey',
	];
	public const LOCAL_FILE_NAME = 'sensitive.parameters.env.local';
	public const MATERIALIZED_FILE_NAME = 'sensitive.parameters.env';
	/**
	 * Key of the module declaration (module.<name>.php) of the sensitive settings, next to 'settings':
	 * 'settings_definitions' => ['<setting>' => ['sensitive' => true]]. Older versions of iTop ignore it.
	 */
	public const MODULE_DECLARATION_KEY = 'settings_definitions';
	/** Start of the lines of the materialized file holding the definition (description, type, default value) of a module setting, as JSON */
	private const DEFINITION_LINE_PREFIX = '#definition ';
	/** "<parameter>" or "<module>.<setting>" */
	public const ID_PATTERN = '/^[A-Za-z0-9_][A-Za-z0-9_.\-]*$/D';
	public const MATERIALIZED_HEADER = '# GENERATED FILE - DO NOT EDIT - overrides go to '.self::LOCAL_FILE_NAME;
	/** Root directory of the sensitive store, only read from the .local file, as "ITOP_SENSITIVE_CONFIG_PATH=/absolute/path" */
	public const CONFIG_PATH_KEY = 'ITOP_SENSITIVE_CONFIG_PATH';

	/** @var string[] */
	private array $aBaseline;
	/** @var string[] */
	private array $aAdded = [];
	/** @var string[] */
	private array $aRemoved = [];
	/** @var array<int, string> line number => raw line */
	private array $aInvalidLines = [];
	private ?string $sConfigPath = null;

	/**
	 * @param string[] $aCoreSensitiveKeys keys of Config::$m_aSettings flagged as sensitive
	 * @param string|null $sLocalContent content of the .local override file (null = no file)
	 */
	public function __construct(array $aCoreSensitiveKeys, ?string $sLocalContent = null)
	{
		$aBaseline = array_unique(array_merge($aCoreSensitiveKeys, self::LEGACY_BASELINE, self::MODULE_BASELINE));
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
	 * Description, type and default value of the settings of a module, given next to the 'sensitive' flag:
	 * 'settings_definitions' => ['<setting>' => ['sensitive' => true, 'type' => 'string', 'description' => '...', 'default' => '']].
	 * They only document the setting in the sensitive configuration file. The default values of 'settings' are not used on purpose:
	 * they may be computed (e.g. a generated key), and then be the actual value of the setting.
	 *
	 * @param string $sModuleName name of the module, without version
	 * @param array<string, mixed> $aModuleInfo arguments given to the module declaration
	 *
	 * @return array<string, array{description?: string, type?: string, default?: mixed}> by identifier, without the settings having none of them
	 */
	public static function ExtractModuleDefinitions(string $sModuleName, array $aModuleInfo): array
	{
		return array_filter(array_map(self::FilterDefinition(...), self::GetDeclaredSettings($sModuleName, $aModuleInfo)));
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

	/**
	 * @param array<int|string, mixed> $aDefinition
	 *
	 * @return array{description?: string, type?: string, default?: mixed}
	 */
	private static function FilterDefinition(array $aDefinition): array
	{
		$aKept = [];
		foreach (['description', 'type'] as $sKey) {
			if (is_string($aDefinition[$sKey] ?? null)) {
				$aKept[$sKey] = $aDefinition[$sKey];
			}
		}
		if (array_key_exists('default', $aDefinition)) {
			$aKept['default'] = $aDefinition['default'];
		}

		return $aKept;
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
			} else {
				$this->aAdded[$sLine] = $sLine;
			}
		}
		$this->aRemoved = array_values($this->aRemoved);
		$this->aAdded = array_values($this->aAdded);
	}

	/** @return string[] */
	public function GetBaseline(): array
	{
		return $this->aBaseline;
	}

	/** @return string[] */
	public function GetAdded(): array
	{
		return $this->aAdded;
	}

	/** @return string[] identifiers removed through .local (as written) */
	public function GetRemoved(): array
	{
		return $this->aRemoved;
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
	 * @throws \ConfigException if an identifier is invalid or both added and removed
	 */
	public function BuildLocalContent(?string $sLocalContent, array $aAdded, array $aRemoved): string
	{
		foreach (array_merge($aAdded, $aRemoved) as $sId) {
			if (!preg_match(self::ID_PATTERN, $sId)) {
				throw new ConfigException('Invalid parameter identifier', ['key' => $sId]);
			}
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

	/**
	 * Read the definitions of the module settings recorded by the last setup in the materialized file.
	 *
	 * @param string $sPath materialized file
	 *
	 * @return array<string, array{description?: string, type?: string, default?: mixed}> by identifier, see {@see ExtractModuleDefinitions()}
	 */
	public static function ReadMaterializedDefinitions(string $sPath): array
	{
		$sContent = (is_file($sPath) && is_readable($sPath)) ? file_get_contents($sPath) : false;
		if ($sContent === false) {
			return [];
		}
		$aDefinitions = [];
		foreach (explode("\n", $sContent) as $sLine) {
			if (!str_starts_with($sLine, self::DEFINITION_LINE_PREFIX)) {
				continue;
			}
			[$sId, $sJson] = explode(' ', substr($sLine, strlen(self::DEFINITION_LINE_PREFIX)), 2) + [1 => ''];
			$aDefinition = json_decode($sJson, true);
			if (preg_match(self::ID_PATTERN, $sId) && is_array($aDefinition)) {
				$aDefinitions[$sId] = self::FilterDefinition($aDefinition);
			}
		}

		return $aDefinitions;
	}

	public function IsSensitive(string $sId): bool
	{
		return in_array($sId, $this->GetEffective(), true);
	}

	/**
	 * Regenerate the materialized file: the effective location of the sensitive store, whether or not it is set in the .local file,
	 * then the baseline list of sensitive parameters, the settings of the modules (including the ones declared by the installed modules)
	 * being at the end, after a comment. Only the ones declared by the modules, and their definitions, are read back by iTop
	 * (see {@see \Config::GetModuleSensitiveKeys()} and {@see \Config::GetModuleSettingsDefinitions()}), the rest is informative.
	 *
	 * @param string|null $sStorePath sensitive store of the environment being set up (<root>/<environment>/<file>)
	 * @param array<string, array{description?: string, type?: string, default?: mixed}> $aModuleDefinitions see {@see ExtractModuleDefinitions()}
	 */
	public function WriteMaterializedFile(string $sPath, ?string $sStorePath = null, array $aModuleDefinitions = []): bool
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
		ksort($aModuleDefinitions);
		foreach ($aModuleDefinitions as $sId => $aDefinition) {
			// Non ASCII characters and line breaks are escaped: always a single line
			$sJson = json_encode($aDefinition, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
			if ($sJson !== false) {
				$sContent .= self::DEFINITION_LINE_PREFIX.$sId.' '.$sJson."\n";
			}
		}

		return file_put_contents($sPath, $sContent, LOCK_EX) !== false;
	}
}
