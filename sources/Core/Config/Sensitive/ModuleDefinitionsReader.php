<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Core\Config\Sensitive;

use PhpParser\ConstExprEvaluationException;
use PhpParser\ConstExprEvaluator;
use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

/**
 * Reads the description and the type that the modules give for their settings, in {@see SensitiveParameters::MODULE_DECLARATION_KEY}:
 * 'settings_definitions' => ['<setting>' => ['type' => 'string', 'description' => '...']].
 * The files of the modules are parsed, never executed: the command line tool may be run by a more privileged user than the web server,
 * which owns these files. Only literal texts are read, anything else is ignored.
 *
 * @since 3.2.5 N°10293
 */
final class ModuleDefinitionsReader
{
	/**
	 * @param string $sModulesDir directory of a compiled environment (env-xxx), holding one directory by module
	 * @param string[]|null $aModuleNames only read these modules (changed in 3.2.5 N°10293), null for all of them
	 *
	 * @param bool $bWithDefaults also read the default values (changed in 3.2.5 N°10293), see {@see ReadContent()}
	 *
	 * @return array<string, array{description?: string, type?: string, default?: mixed}> by identifier "<module>.<setting>", without the settings having none of them
	 */
	public static function ReadDirectory(string $sModulesDir, ?array $aModuleNames = null, bool $bWithDefaults = false): array
	{
		$aDefinitions = [];
		foreach (glob($sModulesDir.'/*/module.*.php') ?: [] as $sFile) {
			if ($aModuleNames !== null && !in_array(basename(dirname($sFile)), $aModuleNames, true)) {
				continue;
			}
			$sContent = is_file($sFile) ? @file_get_contents($sFile) : false;
			if ($sContent !== false) {
				$aDefinitions = array_merge($aDefinitions, self::ReadContent($sContent, $bWithDefaults));
			}
		}

		return $aDefinitions;
	}

	/**
	 * @param string $sContent content of a module.<name>.php file
	 * @param bool $bWithDefaults also read the 'default' of the settings, only when it is made of literals
	 *
	 * @return array<string, array{description?: string, type?: string, default?: mixed}> see {@see ReadDirectory()}
	 */
	public static function ReadContent(string $sContent, bool $bWithDefaults = false): array
	{
		try {
			$aStatements = (new ParserFactory())->create(ParserFactory::PREFER_PHP7)->parse($sContent) ?? [];
		} catch (Error $e) {
			// The descriptions are only informative, and the setup reports the invalid modules
			return [];
		}

		$aDefinitions = [];
		$aCalls = (new NodeFinder())->find($aStatements, fn (Node $oNode): bool => $oNode instanceof Expr\StaticCall
			&& $oNode->name instanceof Node\Identifier && $oNode->name->toString() === 'AddModule');
		foreach ($aCalls as $oCall) {
			$sModuleId = self::EvaluateString(($oCall->args[1] ?? null)?->value);
			$oModuleInfo = ($oCall->args[2] ?? null)?->value;
			if ($sModuleId === null) {
				continue;
			}
			$sModuleName = explode('/', $sModuleId, 2)[0];
			$oSettings = self::GetItems($oModuleInfo)[SensitiveParameters::MODULE_DECLARATION_KEY] ?? null;
			foreach (self::GetItems($oSettings) as $sSetting => $oDefinition) {
				$sId = $sModuleName.'.'.$sSetting;
				$aFields = self::GetItems($oDefinition);
				$aDefinition = array_filter([
					'description' => self::EvaluateString($aFields['description'] ?? null),
					'type' => self::EvaluateString($aFields['type'] ?? null),
				], fn (?string $sText): bool => $sText !== null);
				if ($bWithDefaults) {
					$default = self::EvaluateValue($aFields['default'] ?? null);
					if ($default !== null) {
						$aDefinition['default'] = $default;
					}
				}
				if ($aDefinition !== [] && !str_contains($sModuleName, '.') && preg_match(SensitiveParameters::ID_PATTERN, $sId)) {
					$aDefinitions[$sId] = $aDefinition;
				}
			}
		}

		return $aDefinitions;
	}

	/**
	 * @return array<string, Expr> expressions of an array having literal string keys, empty for anything else
	 */
	private static function GetItems(?Node $oNode): array
	{
		$aItems = [];
		foreach (($oNode instanceof Expr\Array_) ? $oNode->items : [] as $oItem) {
			if ($oItem !== null && $oItem->key instanceof String_) {
				$aItems[$oItem->key->value] = $oItem->value;
			}
		}

		return $aItems;
	}

	/**
	 * @return string|null text made of literals only, null for anything else
	 */
	private static function EvaluateString(?Node $oNode): ?string
	{
		$value = self::EvaluateValue($oNode);

		return is_string($value) ? $value : null;
	}

	/**
	 * @return mixed value made of literals only, null for anything else
	 */
	private static function EvaluateValue(?Node $oNode): mixed
	{
		if (!$oNode instanceof Expr) {
			return null;
		}
		try {
			return (new ConstExprEvaluator())->evaluateSilently($oNode);
		} catch (ConstExprEvaluationException $e) {
			// Computed by the module: not executed, thus unknown
			return null;
		}
	}
}
