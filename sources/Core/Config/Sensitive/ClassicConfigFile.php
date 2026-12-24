<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Core\Config\Sensitive;

use Config;
use ConfigException;
use PhpParser\BuilderFactory;
use PhpParser\ConstExprEvaluationException;
use PhpParser\ConstExprEvaluator;
use PhpParser\Error;
use PhpParser\Lexer\Emulative;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\CloningVisitor;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

/**
 * Edit literal configuration arrays without executing PHP.
 *
 * @since 3.2.5 N°10293
 */
final class ClassicConfigFile
{
	/** @var Node[] */
	private array $aNodes;
	/** @var Node[] */
	private array $aOriginalNodes;
	/** @var array */
	private array $aTokens;
	/** @var array<string, Expr\Array_> */
	private array $aArrays = [];
	private Config $oDefaults;
	/** @var array<string, mixed> parameters to add when rendering */
	private array $aAdditions = [];

	public function __construct(string $sContent)
	{
		$this->oDefaults = new Config(null, false);
		$oLexer = new Emulative(['usedAttributes' => ['comments', 'startLine', 'endLine', 'startTokenPos', 'endTokenPos']]);
		try {
			$this->aOriginalNodes = (new ParserFactory())->create(ParserFactory::PREFER_PHP7, $oLexer)->parse($sContent) ?? [];
		} catch (Error $e) {
			throw new ConfigException('Invalid PHP configuration', ['line' => $e->getStartLine()]);
		}
		$this->aTokens = $oLexer->getTokens();
		$oTraverser = new NodeTraverser();
		$oTraverser->addVisitor(new CloningVisitor());
		$this->aNodes = $oTraverser->traverse($this->aOriginalNodes);
		$aRootVariables = [];
		foreach ($this->aNodes as $oNode) {
			if ($oNode instanceof Expression && $oNode->expr instanceof Expr\Assign
				&& $oNode->expr->var instanceof Expr\Variable
				&& in_array($oNode->expr->var->name, ['MySettings', 'MyModuleSettings'], true)) {
				$sName = $oNode->expr->var->name;
				if (isset($this->aArrays[$sName]) || !$oNode->expr->expr instanceof Expr\Array_) {
					throw new ConfigException('Expected a single literal configuration array', ['array' => $sName]);
				}
				$this->aArrays[$sName] = $oNode->expr->expr;
				$aRootVariables[] = $oNode->expr->var;
			}
		}
		if (!isset($this->aArrays['MySettings'])) {
			throw new ConfigException('Expected a literal MySettings array');
		}
		$oFinder = new NodeFinder();
		foreach ($oFinder->findInstanceOf($this->aNodes, Expr\Variable::class) as $oVariable) {
			if (!is_string($oVariable->name) || $oVariable->name === 'GLOBALS'
				|| (in_array($oVariable->name, ['MySettings', 'MyModuleSettings'], true)
					&& !in_array($oVariable, $aRootVariables, true))) {
				throw new ConfigException('Configuration array mutations or references require manual reconciliation');
			}
		}
		if ($oFinder->findFirst($this->aNodes, static fn (Node $oNode) =>
			$oNode instanceof Expr\Include_ || $oNode instanceof Expr\Eval_
			|| ($oNode instanceof Expr\FuncCall && $oNode->name instanceof Node\Name && strtolower($oNode->name->toString()) === 'extract')) !== null) {
			throw new ConfigException('Dynamic configuration statements require manual reconciliation');
		}
		$this->GetItems();
	}

	/** @return array<string, Expr\ArrayItem> */
	private function GetItems(): array
	{
		$aItems = [];
		foreach ($this->aArrays['MySettings']->items as $oItem) {
			$this->AddItem($aItems, $oItem);
		}
		$aModules = [];
		foreach ($this->aArrays['MyModuleSettings']->items ?? [] as $oModule) {
			if ($oModule === null || !$oModule->key instanceof String_ || !$oModule->value instanceof Expr\Array_
				|| isset($aModules[$oModule->key->value])) {
				throw new ConfigException('Expected unique named module settings arrays');
			}
			$aModules[$oModule->key->value] = true;
			foreach ($oModule->value->items as $oItem) {
				$this->AddItem($aItems, $oItem, $oModule->key->value.'.');
			}
		}

		return $aItems;
	}

	/** @param array<string, Expr\ArrayItem> $aItems */
	private function AddItem(array &$aItems, ?Expr\ArrayItem $oItem, string $sPrefix = ''): void
	{
		if ($oItem === null || !$oItem->key instanceof String_ || $oItem->byRef || $oItem->unpack) {
			throw new ConfigException('Expected named configuration parameters');
		}
		$sId = $sPrefix.$oItem->key->value;
		if (isset($aItems[$sId])) {
			throw new ConfigException('Repeated configuration parameter requires manual reconciliation', ['key' => $sId]);
		}
		$aItems[$sId] = $oItem;
	}

	/** @return string[] identifiers of the parameters, without the keys inside their value */
	public function GetKeys(): array
	{
		return array_keys($this->GetItems());
	}

	/**
	 * @param string $sId identifier, possibly with keys inside the value of a module setting (see {@see SensitiveId})
	 *
	 * @throws \ConfigException if the value containing the key is computed
	 * @since 3.2.5 N°10293 keys inside the value
	 */
	public function Has(string $sId): bool
	{
		[$sName, $aPath] = SensitiveId::Split($sId);
		$oItem = $this->GetItems()[$sName] ?? null;

		return ($oItem !== null) && ($this->FindValueNode($oItem->value, $aPath, $sId) !== null);
	}

	/**
	 * @param string $sId identifier of a parameter of the file, possibly with keys inside the value of a module setting (see {@see SensitiveId})
	 *
	 * @throws \ConfigException if the value is computed
	 * @since 3.2.5 N°10293 keys inside the value
	 */
	public function Get(string $sId): mixed
	{
		[$sName, $aPath] = SensitiveId::Split($sId);
		$oItem = $this->GetItems()[$sName] ?? null;
		$oValue = ($oItem === null) ? null : $this->FindValueNode($oItem->value, $aPath, $sId);
		if ($oValue === null) {
			throw new ConfigException('Missing parameter', ['key' => $sId]);
		}
		try {
			return (new ConstExprEvaluator())->evaluateDirectly($oValue);
		} catch (ConstExprEvaluationException $e) {
			throw new ConfigException('Computed parameter requires manual reconciliation', ['key' => $sId]);
		}
	}

	/**
	 * Remove a parameter. When a key inside the value of a module setting is removed, the arrays left empty are removed as well, up to the setting.
	 *
	 * @param string $sId identifier, possibly with keys inside the value of a module setting (see {@see SensitiveId})
	 *
	 * @since 3.2.5 N°10293 keys inside the value
	 */
	public function Remove(string $sId): void
	{
		[$sName, $aPath] = SensitiveId::Split($sId);
		[$sArray, $sModule, $sProperty] = $this->SplitId($sName);
		$oArray = $this->aArrays[$sArray];
		if ($sModule !== null) {
			foreach ($oArray->items as $oModule) {
				if ($oModule->key->value === $sModule) {
					$oArray = $oModule->value;
					break;
				}
			}
		}
		$this->RemoveFromArray($oArray, array_merge([$sProperty], $aPath), $sId);
	}

	/**
	 * The parameter is written when rendering, formatted as the setup does it (description, default value, order).
	 * A key inside the value of a module setting is added to the array of the setting.
	 *
	 * @param string $sId identifier, possibly with keys inside the value of a module setting (see {@see SensitiveId})
	 *
	 * @since 3.2.5 N°10293 keys inside the value
	 */
	public function Set(string $sId, mixed $value): void
	{
		$this->aAdditions[$sId] = $value;
	}

	/**
	 * Keys of the module settings, to expand the wildcards of the identifiers (see {@see SensitiveId::Expand()}) without evaluating the file.
	 * Only the keys of the literal arrays are listed: any other value is null.
	 *
	 * @return array<string, array<string, mixed>> module => setting => keys tree
	 * @since 3.2.5 N°10293
	 */
	public function GetModuleSettingsKeys(): array
	{
		$aResult = [];
		foreach ($this->GetItems() as $sId => $oItem) {
			[$sArray, $sModule, $sProperty] = $this->SplitId($sId);
			if ($sArray === 'MyModuleSettings') {
				$aResult[$sModule][$sProperty] = self::GetKeysTree($oItem->value);
			}
		}

		return $aResult;
	}

	private static function GetKeysTree(Expr $oValue): mixed
	{
		if (!$oValue instanceof Expr\Array_) {
			return null;
		}
		try {
			$aItems = self::GetArrayItems($oValue, '');
		} catch (ConfigException $e) {
			// Keys not known without evaluating the file: no key to expand
			return null;
		}

		return array_map(static fn (Expr\ArrayItem $oItem) => self::GetKeysTree($oItem->value), $aItems);
	}

	/**
	 * @return array<string, Expr\ArrayItem> items of a literal array, indexed by their key as PHP computes it
	 * @throws \ConfigException if a key is computed
	 */
	private static function GetArrayItems(Expr\Array_ $oArray, string $sId): array
	{
		$aItems = [];
		$iNext = 0;
		foreach ($oArray->items as $oItem) {
			if ($oItem === null || $oItem->byRef || $oItem->unpack) {
				throw new ConfigException('Computed parameter requires manual reconciliation', ['key' => $sId]);
			}
			if ($oItem->key === null) {
				$sKey = (string)$iNext;
			} elseif ($oItem->key instanceof String_ || $oItem->key instanceof Node\Scalar\LNumber) {
				$sKey = (string)$oItem->key->value;
			} else {
				throw new ConfigException('Computed parameter requires manual reconciliation', ['key' => $sId]);
			}
			if (preg_match('/^-?\d+$/D', $sKey) && ((string)(int)$sKey === $sKey)) {
				$iNext = max($iNext, (int)$sKey + 1);
			}
			$aItems[$sKey] = $oItem;
		}

		return $aItems;
	}

	/**
	 * @param string[] $aPath keys inside the value
	 *
	 * @return Expr|null value at the path, null if absent
	 * @throws \ConfigException if a value on the path is computed
	 */
	private function FindValueNode(Expr $oValue, array $aPath, string $sId): ?Expr
	{
		foreach ($aPath as $sKey) {
			if (!$oValue instanceof Expr\Array_) {
				if (self::IsScalarLiteral($oValue)) {
					return null;
				}
				throw new ConfigException('Computed parameter requires manual reconciliation', ['key' => $sId]);
			}
			$oItem = self::GetArrayItems($oValue, $sId)[$sKey] ?? null;
			if ($oItem === null) {
				return null;
			}
			$oValue = $oItem->value;
		}

		return $oValue;
	}

	private static function IsScalarLiteral(Expr $oValue): bool
	{
		return $oValue instanceof Node\Scalar\String_ || $oValue instanceof Node\Scalar\LNumber || $oValue instanceof Node\Scalar\DNumber
			|| ($oValue instanceof Expr\ConstFetch && in_array(strtolower($oValue->name->toString()), ['true', 'false', 'null'], true));
	}

	/**
	 * @param string[] $aPath keys, the first one being the setting
	 *
	 * @return bool true if the array is left empty
	 */
	private function RemoveFromArray(Expr\Array_ $oArray, array $aPath, string $sId): bool
	{
		$sKey = array_shift($aPath);
		$oItem = self::GetArrayItems($oArray, $sId)[$sKey] ?? null;
		if ($oItem === null) {
			return false;
		}
		if ($aPath === []) {
			$oArray->items = array_values(array_filter($oArray->items, static fn ($oOther) => $oOther !== $oItem));

			return $oArray->items === [];
		}
		if (!$oItem->value instanceof Expr\Array_) {
			return false;
		}
		if ($this->RemoveFromArray($oItem->value, $aPath, $sId)) {
			$oArray->items = array_values(array_filter($oArray->items, static fn ($oOther) => $oOther !== $oItem));
		}

		return $oArray->items === [];
	}

	/** @return array{string, ?string, string} */
	private function SplitId(string $sId): array
	{
		if ($this->oDefaults->IsProperty($sId) || in_array($sId, SensitiveParameters::LEGACY_BASELINE, true) || !str_contains($sId, '.')) {
			return ['MySettings', null, $sId];
		}
		[$sModule, $sProperty] = explode('.', $sId, 2);

		return ['MyModuleSettings', $sModule, $sProperty];
	}

	public function Render(): string
	{
		$sContent = (new Standard())->printFormatPreserving($this->aNodes, $this->aOriginalNodes, $this->aTokens);
		foreach ($this->aAdditions as $sId => $value) {
			$sContent = $this->InsertParameter($sContent, $sId, $value);
		}

		return $sContent;
	}

	/**
	 * Insert a parameter in the text of the file, keeping the layout of the rest of the file.
	 */
	private function InsertParameter(string $sContent, string $sId, mixed $value): string
	{
		[$sName, $aPath] = SensitiveId::Split($sId);
		[$sArray, $sModule, $sProperty] = $this->SplitId($sName);
		$aNodes = $this->ParseContent($sContent);
		$oArray = $this->FindArray($aNodes, $sArray);
		if ($oArray === null) {
			$iPos = strrpos($sContent, '?>');
			$sNew = "\n\$$sArray = array(\n);\n";
			$sContent = ($iPos === false) ? $sContent.$sNew : substr($sContent, 0, $iPos).$sNew.substr($sContent, $iPos);
			$oArray = $this->FindArray($this->ParseContent($sContent), $sArray);
		}

		$sIndent = "\t";
		if ($sModule !== null) {
			$sIndent = "\t\t";
			$oModuleArray = null;
			foreach ($oArray->items as $oModule) {
				if ($oModule->key instanceof String_ && $oModule->key->value === $sModule && $oModule->value instanceof Expr\Array_) {
					$oModuleArray = $oModule->value;
					break;
				}
			}
			if ($aPath !== [] && $oModuleArray !== null) {
				$oSetting = self::GetArrayItems($oModuleArray, $sId)[$sProperty] ?? null;
				if ($oSetting !== null) {
					return $this->InsertInsideValue($sContent, $oSetting->value, $aPath, $value, $sId);
				}
			}
			if ($aPath !== []) {
				// The setting is not in the file: it is added with the key only
				$valueWithPath = null;
				SensitiveId::SetIn($valueWithPath, $aPath, $value);
				$value = $valueWithPath;
			}
			if ($oModuleArray === null) {
				$sEntry = "\t".var_export($sModule, true)." => array (\n".$this->oDefaults->RenderParameterForFile($sProperty, $value, $sModule)."\t),\n";

				return $this->InsertAtEnd($sContent, $oArray, $sEntry);
			}
			$oArray = $oModuleArray;
		}
		$sEntry = $this->oDefaults->RenderParameterForFile($sProperty, $value, $sModule);
		if ($sModule === null) {
			// Settings are sorted by name in the file written by the setup
			$aItems = array_values(array_filter($oArray->items, static fn ($oItem) => $oItem?->key instanceof String_));
			$aNames = array_map(static fn ($oItem) => $oItem->key->value, $aItems);
			$aSortedNames = $aNames;
			sort($aSortedNames, SORT_STRING);
			if ($aNames === $aSortedNames) {
				foreach ($aItems as $oItem) {
					if (strcmp($oItem->key->value, $sProperty) > 0) {
						$iStart = $oItem->getComments() !== [] ? $oItem->getComments()[0]->getStartFilePos() : $oItem->getStartFilePos();

						return substr($sContent, 0, $iStart).ltrim($sEntry, "\t")."\n".$sIndent.substr($sContent, $iStart);
					}
				}
			}
			$sEntry = "\n".$sEntry;
		}

		return $this->InsertAtEnd($sContent, $oArray, $sEntry);
	}

	/**
	 * Insert a key inside the value of a module setting, creating the missing arrays
	 *
	 * @param string[] $aPath keys inside the value
	 * @throws \ConfigException if the key is already there or if a value on the path is not a literal array
	 */
	private function InsertInsideValue(string $sContent, Expr $oValue, array $aPath, mixed $value, string $sId): string
	{
		$sIndent = "\t\t\t";
		foreach ($aPath as $i => $sKey) {
			if (!$oValue instanceof Expr\Array_) {
				throw new ConfigException('Parameter inside a value that is not an array requires manual reconciliation', ['key' => $sId]);
			}
			$oItem = self::GetArrayItems($oValue, $sId)[$sKey] ?? null;
			if ($oItem === null) {
				$valueToInsert = null;
				SensitiveId::SetIn($valueToInsert, array_slice($aPath, $i + 1), $value);
				$sExport = str_replace("\n", "\n".$sIndent, var_export($valueToInsert, true));
				$sEntry = $sIndent.var_export(preg_match('/^(0|-?[1-9]\d*)$/D', $sKey) ? (int)$sKey : $sKey, true).' => '.$sExport.",\n";

				return $this->InsertAtEnd($sContent, $oValue, $sEntry);
			}
			$oValue = $oItem->value;
			$sIndent .= "\t";
		}
		throw new ConfigException('Repeated configuration parameter requires manual reconciliation', ['key' => $sId]);
	}

	/**
	 * @param string $sEntry lines to add, indented, ending with a line break
	 */
	private function InsertAtEnd(string $sContent, Expr\Array_ $oArray, string $sEntry): string
	{
		$iClose = $oArray->getEndFilePos();
		$iPos = $iClose;
		while ($iPos > 0 && in_array($sContent[$iPos - 1], [' ', "\t"], true)) {
			$iPos--;
		}
		if ($iPos === 0 || $sContent[$iPos - 1] !== "\n") {
			// Array on a single line: the closing bracket goes on its own line, indented as the line of the array
			$iLineStart = strrpos(substr($sContent, 0, $iClose), "\n");
			$iLineStart = ($iLineStart === false) ? 0 : $iLineStart + 1;
			preg_match('/^[ \t]*/', substr($sContent, $iLineStart, $iClose - $iLineStart), $aIndent);
			$sEntry = "\n".$sEntry.$aIndent[0];
			$iPos = $iClose;
		}
		$oLast = end($oArray->items) ?: null;
		if ($oLast !== null && !str_contains(substr($sContent, $oLast->getEndFilePos() + 1, $iPos - $oLast->getEndFilePos() - 1), ',')) {
			$sContent = substr($sContent, 0, $oLast->getEndFilePos() + 1).','.substr($sContent, $oLast->getEndFilePos() + 1);
			$iPos++;
		}

		return substr($sContent, 0, $iPos).$sEntry.substr($sContent, $iPos);
	}

	/**
	 * @return Node[]
	 */
	private function ParseContent(string $sContent): array
	{
		$oLexer = new Emulative(['usedAttributes' => ['comments', 'startFilePos', 'endFilePos']]);
		try {
			return (new ParserFactory())->create(ParserFactory::PREFER_PHP7, $oLexer)->parse($sContent) ?? [];
		} catch (Error $e) {
			throw new ConfigException('Invalid PHP configuration', ['line' => $e->getStartLine()]);
		}
	}

	/**
	 * @param Node[] $aNodes
	 */
	private function FindArray(array $aNodes, string $sName): ?Expr\Array_
	{
		foreach ($aNodes as $oNode) {
			if ($oNode instanceof Expression && $oNode->expr instanceof Expr\Assign
				&& $oNode->expr->var instanceof Expr\Variable && $oNode->expr->var->name === $sName
				&& $oNode->expr->expr instanceof Expr\Array_) {
				return $oNode->expr->expr;
			}
		}

		return null;
	}
}
