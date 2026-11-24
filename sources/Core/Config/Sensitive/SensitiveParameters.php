<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Core\Config\Sensitive;

/**
 * Classification of sensitive parameters (N°10293).
 *
 * Effective set = baseline (coded, never editable from the UI) ∪ additions (.local) − removals (.local).
 * A removal always wins over an addition.
 *
 * @since 3.3.0 N°10293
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
	public const ID_PATTERN = '/^[A-Za-z0-9_][A-Za-z0-9_.\-]*$/';
	public const MATERIALIZED_HEADER = '# GENERATED FILE - DO NOT EDIT - overrides go to '.self::LOCAL_FILE_NAME;

	/** @var string[] */
	private array $aBaseline;
	/** @var string[] */
	private array $aAdded = [];
	/** @var string[] */
	private array $aRemoved = [];
	/** @var array<int, string> line number => raw line */
	private array $aInvalidLines = [];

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

	private function ParseLocalContent(string $sContent): void
	{
		foreach (preg_split('/\R/', $sContent) as $iIndex => $sRawLine) {
			$sLine = trim($sRawLine);
			if ($sLine === '' || str_starts_with($sLine, '#')) {
				continue;
			}
			$bRemove = false;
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

	public function IsSensitive(string $sId): bool
	{
		return in_array($sId, $this->GetEffective(), true);
	}

	/**
	 * Regenerate the (informative only) materialized list
	 */
	public function WriteMaterializedFile(string $sPath): bool
	{
		$sContent = self::MATERIALIZED_HEADER."\n".implode("\n", $this->aBaseline)."\n";

		return file_put_contents($sPath, $sContent, LOCK_EX) !== false;
	}
}
