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
 * @since 3.2.4 N°10293
 */
final class ClassicConfigFile
{
	/** @var Node[] @since 3.2.4 N°10293 */
	private array $aNodes;
	/** @var Node[] @since 3.2.4 N°10293 */
	private array $aOriginalNodes;
	/** @var array @since 3.2.4 N°10293 */
	private array $aTokens;
	/** @var array<string, Expr\Array_> @since 3.2.4 N°10293 */
	private array $aArrays = [];
	/** @since 3.2.4 N°10293 */
	private Config $oDefaults;

	/** @since 3.2.4 N°10293 */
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

	/** @return array<string, Expr\ArrayItem> @since 3.2.4 N°10293 */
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

	/** @param array<string, Expr\ArrayItem> $aItems @since 3.2.4 N°10293 */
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

	/** @return string[] @since 3.2.4 N°10293 */
	public function GetKeys(): array
	{
		return array_keys($this->GetItems());
	}

	/** @since 3.2.4 N°10293 */
	public function Get(string $sId): mixed
	{
		try {
			return (new ConstExprEvaluator())->evaluateDirectly($this->GetItems()[$sId]->value);
		} catch (ConstExprEvaluationException $e) {
			throw new ConfigException('Computed parameter requires manual reconciliation', ['key' => $sId]);
		}
	}

	/** @since 3.2.4 N°10293 */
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
		$oArray->items = array_values(array_filter($oArray->items, static fn ($oItem) => $oItem->key->value !== $sProperty));
	}

	/** @since 3.2.4 N°10293 */
	public function Set(string $sId, mixed $value): void
	{
		[$sArray, $sModule, $sProperty] = $this->SplitId($sId);
		if (!isset($this->aArrays[$sArray])) {
			$this->aArrays[$sArray] = new Expr\Array_();
			$this->aNodes[] = new Expression(new Expr\Assign(new Expr\Variable($sArray), $this->aArrays[$sArray]));
		}
		$oArray = $this->aArrays[$sArray];
		if ($sModule !== null) {
			$oModuleArray = null;
			foreach ($oArray->items as $oModule) {
				if ($oModule->key->value === $sModule) {
					$oModuleArray = $oModule->value;
					break;
				}
			}
			if ($oModuleArray === null) {
				$oModuleArray = new Expr\Array_();
				$oArray->items[] = new Expr\ArrayItem($oModuleArray, new String_($sModule));
			}
			$oArray = $oModuleArray;
		}
		$oArray->items[] = new Expr\ArrayItem((new BuilderFactory())->val($value), new String_($sProperty));
	}

	/** @return array{string, ?string, string} @since 3.2.4 N°10293 */
	private function SplitId(string $sId): array
	{
		if ($this->oDefaults->IsProperty($sId) || in_array($sId, SensitiveParameters::LEGACY_BASELINE, true) || !str_contains($sId, '.')) {
			return ['MySettings', null, $sId];
		}
		[$sModule, $sProperty] = explode('.', $sId, 2);

		return ['MyModuleSettings', $sModule, $sProperty];
	}

	/** @since 3.2.4 N°10293 */
	public function Render(): string
	{
		return (new Standard())->printFormatPreserving($this->aNodes, $this->aOriginalNodes, $this->aTokens);
	}
}
