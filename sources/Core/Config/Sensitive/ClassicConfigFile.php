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

	/** @return string[] */
	public function GetKeys(): array
	{
		return array_keys($this->GetItems());
	}

	public function Get(string $sId): mixed
	{
		try {
			return (new ConstExprEvaluator())->evaluateDirectly($this->GetItems()[$sId]->value);
		} catch (ConstExprEvaluationException $e) {
			throw new ConfigException('Computed parameter requires manual reconciliation', ['key' => $sId]);
		}
	}

	public function Remove(string $sId): void
	{
		[$sArray, $sModule, $sProperty] = $this->SplitId($sId);
		$oArray = $this->aArrays[$sArray];
		if ($sModule !== null) {
			foreach ($oArray->items as $oModule) {
				if ($oModule->key->value === $sModule) {
					$oArray = $oModule->value;
					break;
				}
			}
		}
		$iCount = count($oArray->items);
		$oArray->items = array_values(array_filter($oArray->items, static fn ($oItem) => $oItem->key->value !== $sProperty));
		if ($sModule !== null && $oArray->items === [] && $iCount > 0) {
			// All the settings of the module are gone: the module is not listed anymore
			$this->aArrays[$sArray]->items = array_values(array_filter($this->aArrays[$sArray]->items, static fn ($oModule) => $oModule->key->value !== $sModule));
		}
	}

	/**
	 * The parameter is written when rendering, formatted as the setup does it (description, default value, order)
	 */
	public function Set(string $sId, mixed $value): void
	{
		$this->aAdditions[$sId] = $value;
	}

	/** @return array{string, ?string, string} */
	private function SplitId(string $sId): array
	{
		if ($this->oDefaults->IsProperty($sId) || SensitiveParameters::IsLegacySetting($sId) || !str_contains($sId, '.')) {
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
		[$sArray, $sModule, $sProperty] = $this->SplitId($sId);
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
			$sEntry = "\n".$sEntry;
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
