<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Core\Config\Sensitive;

/**
 * Identifier of a sensitive parameter (N°10293).
 *
 * - core or legacy parameter: "<setting>" (e.g. "db_pwd", "email_transport_smtp.password");
 * - module setting: "<module>.<setting>", the module name never contains a dot;
 * - key inside the array value of a module setting: "<module>.<setting>[<key>][<key>]...",
 *   e.g. "combodo-saml.sp[privateKey]". A key can be "*" to match any key at this level
 *   ("combodo-hybridauth.providers[*][keys][secret]"): such an identifier is a pattern, used in the classification only.
 *   The sensitive configuration file and the reports always use the concrete identifiers ("...providers[Google][keys][secret]").
 *
 * Brackets are used instead of dots inside the value, as setting names and array keys may contain dots.
 *
 * @since 3.2.5 N°10293
 */
final class SensitiveId
{
	/** Any key at this level of the array */
	public const WILDCARD = '*';
	/** "<name>" optionally followed by "[<key>]" segments */
	public const PATTERN = '/^[A-Za-z0-9_][A-Za-z0-9_.\-]*(?:\[(?:\*|[A-Za-z0-9_.\-]+)\])*$/D';

	/**
	 * @return array{0: string, 1: string[]} name before the first bracket ("<module>.<setting>" or "<setting>") and keys inside the value
	 */
	public static function Split(string $sId): array
	{
		$iPos = strpos($sId, '[');
		if ($iPos === false) {
			return [$sId, []];
		}
		preg_match_all('/\[([^\]]*)\]/', substr($sId, $iPos), $aMatches);

		return [substr($sId, 0, $iPos), $aMatches[1]];
	}

	/**
	 * @param string[]|int[] $aPath
	 */
	public static function Build(string $sName, array $aPath): string
	{
		return $sName.implode('', array_map(static fn ($sKey) => '['.$sKey.']', $aPath));
	}

	public static function IsValid(string $sId): bool
	{
		return preg_match(self::PATTERN, $sId) === 1;
	}

	/**
	 * @return bool true if the identifier designates a key inside the value of a setting
	 */
	public static function HasPath(string $sId): bool
	{
		return str_contains($sId, '[');
	}

	/**
	 * @return bool true if the identifier contains a wildcard key
	 */
	public static function IsPattern(string $sId): bool
	{
		return str_contains($sId, '['.self::WILDCARD.']');
	}

	/**
	 * @return string "<module>.<setting>" or "<setting>": the identifier without its keys
	 */
	public static function GetName(string $sId): string
	{
		return self::Split($sId)[0];
	}

	/**
	 * Whether $sCovering designates $sId or one of its parents: the value of $sId is part of the value of $sCovering.
	 * A wildcard of $sCovering matches any key.
	 */
	public static function Covers(string $sCovering, string $sId): bool
	{
		if ($sCovering === $sId) {
			return true;
		}
		[$sCoveringName, $aCoveringPath] = self::Split($sCovering);
		[$sName, $aPath] = self::Split($sId);
		if (($sCoveringName !== $sName) || (count($aCoveringPath) > count($aPath))) {
			return false;
		}
		foreach ($aCoveringPath as $i => $sKey) {
			if (($sKey !== self::WILDCARD) && ($sKey !== $aPath[$i])) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Concrete identifiers designated by identifiers that may be patterns. The wildcards are expanded on the keys present in the module
	 * settings and on the known concrete identifiers (e.g. the ones of the sensitive configuration file).
	 * An identifier covered by another one of the result is removed: its value is part of the value of the other one.
	 *
	 * @param string[] $aIds identifiers, possibly patterns
	 * @param array<string, array<string, mixed>> $aModuleSettings module settings ($MyModuleSettings) used to expand the wildcards
	 * @param string[] $aKnownIds concrete identifiers matched by the patterns
	 *
	 * @return string[] sorted concrete identifiers
	 */
	public static function Expand(array $aIds, array $aModuleSettings, array $aKnownIds = []): array
	{
		$aResult = [];
		foreach ($aIds as $sId) {
			if (!self::IsPattern($sId)) {
				$aResult[$sId] = $sId;
				continue;
			}
			[$sName, $aPath] = self::Split($sId);
			$aNameParts = explode('.', $sName, 2);
			if ((count($aNameParts) === 2) && isset($aModuleSettings[$aNameParts[0]]) && is_array($aModuleSettings[$aNameParts[0]])
				&& array_key_exists($aNameParts[1], $aModuleSettings[$aNameParts[0]])) {
				foreach (self::ExpandPath($aModuleSettings[$aNameParts[0]][$aNameParts[1]], $aPath) as $aConcretePath) {
					$sConcrete = self::Build($sName, $aConcretePath);
					$aResult[$sConcrete] = $sConcrete;
				}
			}
			foreach ($aKnownIds as $sKnownId) {
				if (!self::IsPattern($sKnownId) && (count(self::Split($sKnownId)[1]) === count($aPath)) && self::Covers($sId, $sKnownId)) {
					$aResult[$sKnownId] = $sKnownId;
				}
			}
		}

		return self::RemoveCovered(array_values($aResult));
	}

	/**
	 * @param string[] $aIds concrete identifiers
	 *
	 * @return string[] sorted identifiers, without the ones covered by another one of the list
	 */
	public static function RemoveCovered(array $aIds): array
	{
		$aIds = array_values(array_unique($aIds));
		$aResult = [];
		foreach ($aIds as $sId) {
			$bCovered = false;
			if (self::HasPath($sId)) {
				foreach ($aIds as $sOther) {
					if (($sOther !== $sId) && self::Covers($sOther, $sId)) {
						$bCovered = true;
						break;
					}
				}
			}
			if (!$bCovered) {
				$aResult[] = $sId;
			}
		}
		sort($aResult);

		return $aResult;
	}

	/**
	 * @param string[] $aPath keys, possibly wildcards
	 *
	 * @return array<int, array<int, string>> concrete paths present in the value
	 */
	private static function ExpandPath(mixed $value, array $aPath): array
	{
		if ($aPath === []) {
			return [[]];
		}
		if (!is_array($value)) {
			return [];
		}
		$sKey = array_shift($aPath);
		$aKeys = ($sKey === self::WILDCARD) ? array_map('strval', array_keys($value)) : (array_key_exists($sKey, $value) ? [$sKey] : []);
		$aResult = [];
		foreach ($aKeys as $sConcreteKey) {
			if (!preg_match('/^[A-Za-z0-9_.\-]+$/D', $sConcreteKey)) {
				// Not addressable by an identifier
				continue;
			}
			foreach (self::ExpandPath($value[$sConcreteKey], $aPath) as $aSubPath) {
				$aResult[] = array_merge([$sConcreteKey], $aSubPath);
			}
		}

		return $aResult;
	}

	/**
	 * @param string[] $aPath concrete keys
	 */
	public static function HasIn(mixed $value, array $aPath): bool
	{
		foreach ($aPath as $sKey) {
			if (!is_array($value) || !array_key_exists($sKey, $value)) {
				return false;
			}
			$value = $value[$sKey];
		}

		return true;
	}

	/**
	 * @param string[] $aPath concrete keys
	 *
	 * @return mixed value at the path, null if absent
	 */
	public static function GetIn(mixed $value, array $aPath): mixed
	{
		foreach ($aPath as $sKey) {
			if (!is_array($value) || !array_key_exists($sKey, $value)) {
				return null;
			}
			$value = $value[$sKey];
		}

		return $value;
	}

	/**
	 * Set the value at the path, creating the missing arrays. A scalar met on the way is replaced by an array.
	 *
	 * @param string[] $aPath concrete keys
	 */
	public static function SetIn(mixed &$container, array $aPath, mixed $value): void
	{
		if ($aPath === []) {
			$container = $value;

			return;
		}
		if (!is_array($container)) {
			$container = [];
		}
		$sKey = array_shift($aPath);
		if (!array_key_exists($sKey, $container)) {
			$container[$sKey] = null;
		}
		self::SetIn($container[$sKey], $aPath, $value);
	}

	/**
	 * Remove the value at the path. The arrays left empty by the removal are removed as well, except the container itself.
	 *
	 * @param string[] $aPath concrete keys, at least one
	 */
	public static function UnsetIn(mixed &$container, array $aPath): void
	{
		if (($aPath === []) || !is_array($container)) {
			return;
		}
		$sKey = array_shift($aPath);
		if (!array_key_exists($sKey, $container)) {
			return;
		}
		if ($aPath === []) {
			unset($container[$sKey]);

			return;
		}
		self::UnsetIn($container[$sKey], $aPath);
		if ($container[$sKey] === []) {
			unset($container[$sKey]);
		}
	}
}
