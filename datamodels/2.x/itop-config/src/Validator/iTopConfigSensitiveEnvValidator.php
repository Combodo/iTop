<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Config\Validator;

use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use Throwable;

/**
 * N°10293 / D-035: prevent the config editor from reading secrets carried by environment / server variables
 * referenced by the placeholders of the sensitive store.
 *
 * Checks are done on NAMES only (never on secret values, which would create a guessing oracle).
 */
class iTopConfigSensitiveEnvValidator
{
	private const PLACEHOLDER_PATTERN = '/%(?:env|server)\((\w+)\)/';

	/**
	 * @param string[] $aProtectedNames variable names used by the placeholders of the sensitive store
	 */
	public function __construct(private readonly array $aProtectedNames)
	{
	}

	/**
	 * AST check of the submitted PHP code
	 *
	 * @return bool true if the code may read a protected variable
	 */
	public function IsCodeReadingProtectedVariables(string $sConfig): bool
	{
		$aNodes = (new ParserFactory())->create(ParserFactory::PREFER_PHP7)->parse($sConfig) ?? [];
		$aProtected = array_map('strtoupper', $this->aProtectedNames);
		$oVisitor = new class ($aProtected) extends NodeVisitorAbstract {
			public bool $bViolation = false;
			private array $aCheckedVariables = [];

			public function __construct(private readonly array $aProtected)
			{
			}

			public function enterNode(Node $node)
			{
				if ($node instanceof Node\Expr\ArrayDimFetch && $node->var instanceof Node\Expr\Variable && $this->IsEnvSuperGlobal($node->var)) {
					// $_SERVER['LITERAL'] is allowed unless LITERAL is protected
					$this->aCheckedVariables[spl_object_id($node->var)] = true;
					if (!($node->dim instanceof Node\Scalar\String_) || in_array(strtoupper($node->dim->value), $this->aProtected, true)) {
						$this->bViolation = true;
					}
				} elseif ($node instanceof Node\Expr\Variable) {
					if (!is_string($node->name) || $node->name === 'GLOBALS') {
						$this->bViolation = true; // dynamic variable name or $GLOBALS
					} elseif ($this->IsEnvSuperGlobal($node) && !isset($this->aCheckedVariables[spl_object_id($node)])) {
						$this->bViolation = true; // whole $_SERVER / $_ENV
					}
				}

				return null;
			}

			private function IsEnvSuperGlobal(Node\Expr\Variable $oVar): bool
			{
				return is_string($oVar->name) && in_array($oVar->name, ['_SERVER', '_ENV'], true);
			}
		};
		$oTraverser = new NodeTraverser();
		$oTraverser->addVisitor($oVisitor);
		$oTraverser->traverse($aNodes);

		return $oVisitor->bViolation;
	}

	/**
	 * Check of the evaluated (non resolved) values: placeholders referencing a protected variable
	 *
	 * @param array $aValues evaluated $MySettings / $MyModuleSettings
	 */
	public function AreValuesReferencingProtectedVariables(array $aValues): bool
	{
		$aProtected = array_map('strtoupper', $this->aProtectedNames);
		$bFound = false;
		array_walk_recursive($aValues, function ($value, $key) use ($aProtected, &$bFound) {
			foreach ([$key, $value] as $item) {
				if (is_string($item) && preg_match_all(self::PLACEHOLDER_PATTERN, $item, $aMatches)) {
					if (count(array_intersect(array_map('strtoupper', $aMatches[1]), $aProtected)) > 0) {
						$bFound = true;
					}
				}
			}
		});

		return $bFound;
	}

	/**
	 * Evaluate a config file in isolation, without resolving placeholders
	 *
	 * @return array{0: array, 1: array} $MySettings and $MyModuleSettings
	 */
	public static function ReadRawArrays(string $sFile): array
	{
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
			return [[], []];
		}
	}

	/**
	 * @return bool true if the submitted config must be refused
	 */
	public function Check(string $sConfig, string $sEvaluatedFile): bool
	{
		return $this->IsCodeReadingProtectedVariables($sConfig)
			|| $this->AreValuesReferencingProtectedVariables(self::ReadRawArrays($sEvaluatedFile));
	}
}
