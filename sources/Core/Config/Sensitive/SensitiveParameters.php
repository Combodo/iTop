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
	/** @see SensitiveId for the syntax, including the keys inside the value of a module setting ("<module>.<setting>[<key>]") */
	public const ID_PATTERN = SensitiveId::PATTERN;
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
	 *
	 * A key inside the value of a setting is declared either by nesting the definition, as the value is shaped
	 * ('<setting>' => ['<key>' => ['sensitive' => true]]), or with the bracket syntax of {@see SensitiveId} ('<setting>[<key>]' => ['sensitive' => true]).
	 *
	 * @param string $sModuleName name of the module, without version
	 * @param array<string, mixed> $aModuleInfo arguments given to the module declaration
	 *
	 * @return string[] sorted identifiers, as "<module>.<setting>" or "<module>.<setting>[<key>]"
	 */
	public static function ExtractModuleDeclaredKeys(string $sModuleName, array $aModuleInfo): array
	{
		$aDefinitions = $aModuleInfo[self::MODULE_DECLARATION_KEY] ?? null;
		if (!is_array($aDefinitions) || str_contains($sModuleName, '.')) {
			return [];
		}

		$aKeys = [];
		foreach ($aDefinitions as $sSetting => $aDefinition) {
			if (is_string($sSetting) && is_array($aDefinition)) {
				self::CollectDeclaredKeys($sModuleName.'.'.$sSetting, $aDefinition, $aKeys);
			}
		}
		sort($aKeys);

		return array_values($aKeys);
	}

	/**
	 * @param string $sId identifier of the setting, or of the key inside its value, that $aDefinition describes
	 * @param array<int|string, mixed> $aDefinition 'sensitive' flag, and/or definitions of the keys inside the value
	 * @param array<string, string> $aKeys identifiers found so far (output)
	 */
	private static function CollectDeclaredKeys(string $sId, array $aDefinition, array &$aKeys): void
	{
		if (($aDefinition['sensitive'] ?? false) === true && preg_match(self::ID_PATTERN, $sId)) {
			$aKeys[$sId] = $sId;
		}
		foreach ($aDefinition as $key => $aChild) {
			if ($key !== 'sensitive' && is_array($aChild)) {
				self::CollectDeclaredKeys($sId.'['.$key.']', $aChild, $aKeys);
			}
		}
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
	 * @param string $sId concrete identifier
	 *
	 * @return bool true if the parameter is in the effective set, or is a key inside the value of a parameter of the effective set
	 *   (possibly through a wildcard): "x.sp[privateKey]" is sensitive when "x.sp" or "x.sp[privateKey]" or "x.sp[*]" is.
	 * @since 3.2.5 N°10293 keys inside the value of a module setting
	 */
	public function IsSensitive(string $sId): bool
	{
		$aEffective = $this->GetEffective();
		if (in_array($sId, $aEffective, true)) {
			return true;
		}
		if (!SensitiveId::HasPath($sId)) {
			// Only a key inside a value can be covered by another identifier
			return false;
		}
		foreach ($aEffective as $sEffectiveId) {
			if (SensitiveId::Covers($sEffectiveId, $sId)) {
				return true;
			}
		}

		return false;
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
			if (str_contains($sId, '.') && !$oDefinitions->IsProperty(SensitiveId::GetName($sId))) {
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
