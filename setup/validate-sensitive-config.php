<?php

if (PHP_SAPI !== 'cli') {
	// N°10293: filesystem-only tool, never reachable from the web
	http_response_code(403);
	exit;
}

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 *
 * N°10293 - Consistency check and explicit filesystem reconciliation.
 * Usage: php setup/validate-sensitive-config.php [--check|--fix] [--add=<parameters>] [--remove=<parameters>] [--clean] [--yes] [--env=<env>] [--help]
 * Exit codes: 0 = no error, 1 = at least one error, 2 = invalid usage
 */

use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigDiagnostic;
use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigReconciler;
use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;
use Combodo\iTop\Core\Config\Sensitive\SensitiveParameters;

require_once __DIR__.'/../approot.inc.php';
require_once APPROOT.'core/config.class.inc.php';

const USAGE = "Check and reconcile the standard and the sensitive configuration files.\n"
	."\n"
	."Usage: php setup/validate-sensitive-config.php [command] [options]\n"
	."\n"
	."Commands (without any, --check is used):\n"
	."  --check                Read-only check of the files and of their permissions\n"
	."  --fix                  Move each parameter to the right file and protect the sensitive file\n"
	."  --add=<parameters>     Classify parameters as sensitive, then --fix (comma separated, repeatable)\n"
	."  --remove=<parameters>  Declassify parameters, then --fix (comma separated, repeatable)\n"
	."  --clean                Clean data/sensitive.parameters.env.local (lines without effect, missing +) without moving\n"
	."                         any parameter; combined with --fix, --add or --remove, the files are also reconciled\n"
	."\n"
	."Options:\n"
	."  --env=<env>            iTop environment (default: production)\n"
	."  --backup               Create private timestamped backups of the files before replacing them (none by default)\n"
	."  --backup-dir=<path>    Directory of the backups, implies --backup: absolute path of an existing directory\n"
	."                         (default: next to the files). The backups contain the original values: protect them\n"
	."  --web-user=<user>      Web server user, whose group must read the sensitive file\n"
	."                         (default: the first existing among www-data, apache, nginx, http, www, httpd; IIS_IUSRS on Windows)\n"
	."  -y, --yes              Do not ask for the confirmation (for scripts)\n"
	."  -h, --help             Display this help\n"
	."\n"
	."Examples:\n"
	."  sudo php setup/validate-sensitive-config.php\n"
	."  sudo php setup/validate-sensitive-config.php --fix --backup\n"
	."  sudo php setup/validate-sensitive-config.php --add=my_param --remove=other_param\n"
	."\n"
	."Run this tool as root (or as the system administrator); --check also works as the web server user.\n"
	."A change is only written after typing APPLY. Conflicting values require a manual decision: --fix never selects one.\n"
	."ITOP_SENSITIVE_CONFIG_PATH=<absolute path> in data/sensitive.parameters.env.local selects the root directory of the\n"
	."sensitive configuration (default: conf/); the environment subdirectory is always appended.\n"
	."Exit codes: 0 = no error, 1 = at least one error, 2 = invalid usage\n";

/**
 * Applies an ANSI style, only when the output is a terminal (never in a pipe or a log) and NO_COLOR is not set
 */
function Colorize(string $sText, string $sStyle): string
{
	static $bColor = null;
	$bColor ??= function_exists('posix_isatty') && posix_isatty(STDOUT) && (getenv('NO_COLOR') === false);

	return $bColor ? "\033[{$sStyle}m$sText\033[0m" : $sText;
}

/**
 * Prints a section title
 */
function PrintTitle(string $sTitle): void
{
	echo "\n".Colorize($sTitle, '1')."\n";
}

/**
 * Prints aligned rows: a colored tag, a parameter name and a text, optionally followed by a detail line
 *
 * @param array<int, array{tag: string, style: string, name?: string, text: string, detail?: string}> $aRows
 */
function PrintRows(array $aRows): void
{
	$iTagWidth = 0;
	$iNameWidth = 0;
	foreach ($aRows as $aRow) {
		$iTagWidth = max($iTagWidth, strlen($aRow['tag']));
		$iNameWidth = max($iNameWidth, strlen($aRow['name'] ?? ''));
	}
	foreach ($aRows as $aRow) {
		$sLine = '  '.Colorize(str_pad($aRow['tag'], $iTagWidth), $aRow['style']).'  ';
		if ($iNameWidth > 0) {
			$sLine .= Colorize(str_pad($aRow['name'] ?? '', $iNameWidth), '1').'  ';
		}
		echo $sLine.$aRow['text']."\n";
		if (isset($aRow['detail'])) {
			echo '  '.str_repeat(' ', $iTagWidth + 2 + ($iNameWidth > 0 ? $iNameWidth + 2 : 0)).Colorize($aRow['detail'], '2')."\n";
		}
	}
}

/**
 * @return array{tag: string, style: string, text: string}
 */
function MakeRow(string $sTag, string $sText, string $sName = '', ?string $sDetail = null): array
{
	$aStyles = ['ERROR' => '1;31', 'WARNING' => '33', 'INFO' => '36', 'OK' => '1;32', 'CONFLICT' => '1;31', 'BACKUP' => '36'];
	$aRow = ['tag' => $sTag, 'style' => $aStyles[$sTag] ?? '1;34', 'name' => $sName, 'text' => $sText];
	if ($sDetail !== null) {
		$aRow['detail'] = $sDetail;
	}

	return $aRow;
}

function PrintError(string $sMessage): void
{
	PrintRows([MakeRow('ERROR', $sMessage)]);
}

function PrintHeader(string $sEnv, SensitiveConfigStore $oStore, string $sConfigFile): void
{
	echo Colorize('iTop sensitive configuration', '1').", environment $sEnv\n";
	echo '  Standard configuration:  '.$sConfigFile."\n";
	echo '  Sensitive configuration: '.$oStore->GetPath().($oStore->Exists() ? '' : Colorize(' (missing)', '1;31'))."\n";
}

/**
 * Describes a reconciliation step
 *
 * @param array{action: string, key: string, target?: string} $aStep
 */
function MakePlanRow(array $aStep): array
{
	$bToStandard = ($aStep['target'] ?? 'yaml') === 'classic';
	switch ($aStep['action']) {
		case SensitiveConfigDiagnostic::PLAN_MOVE:
			$sText = 'Move to the '.($bToStandard ? 'standard' : 'sensitive').' configuration';
			break;
		case SensitiveConfigDiagnostic::PLAN_DEDUPE:
			$sText = 'Same value in both files: remove it from the '.($bToStandard ? 'sensitive' : 'standard').' configuration';
			break;
		default:
			$sText = 'Different values in both files: manual decision required';
	}

	return MakeRow($aStep['action'], $sText, $aStep['key']);
}

/**
 * @param array<int, array{line: int, id: string}> $aNormalized
 * @param array<int, array{line: int, id: string, reason: string}> $aRemoved
 *
 * @return array<int, array{tag: string, style: string, name?: string, text: string}>
 */
function MakeCleanRows(array $aNormalized, array $aRemoved): array
{
	$aRows = [];
	foreach ($aNormalized as $aLine) {
		$aRows[] = MakeRow('CLEAN', "Line {$aLine['line']}: add the missing + before the parameter", $aLine['id']);
	}
	foreach ($aRemoved as $aLine) {
		// The content of an invalid line is never displayed
		$aRows[] = MakeRow('CLEAN', "Line {$aLine['line']}: drop the line, ".str_replace('_', ' ', $aLine['reason']), $aLine['id']);
	}

	return $aRows;
}

/**
 * Splits the remediation command from the message, to display it on its own line
 *
 * @param array{severity: string, code: string, key: string, message: string} $aFinding
 */
function MakeFindingRow(array $aFinding): array
{
	$aParts = explode(' - remediation: ', $aFinding['message'], 2);
	$aRow = MakeRow($aFinding['severity'], $aParts[0], $aFinding['key'], isset($aParts[1]) ? 'Fix: '.$aParts[1] : null);
	$aRow['text'] .= ' '.Colorize('('.$aFinding['code'].')', '2');

	return $aRow;
}

/**
 * Asks for the explicit confirmation of the changes
 */
function Confirm(bool $bAssumeYes): bool
{
	if ($bAssumeYes) {
		return true;
	}
	echo "\nType APPLY to confirm: ";
	$sConfirmation = fgets(STDIN);

	return $sConfirmation !== false && trim($sConfirmation) === 'APPLY';
}

function Cancel(): void
{
	fwrite(STDERR, "Cancelled; no files changed (use --yes to skip the confirmation).\n");
	exit(1);
}

function DescribeBackups(bool $bBackup, ?string $sBackupDir, string $sWhat): string
{
	if (!$bBackup) {
		return 'No backup (use --backup to create them)';
	}

	return "Private timestamped backups ".($sBackupDir === null ? 'next to the files' : "in $sBackupDir")." before replacing $sWhat";
}

function DetectWebUser(): string
{
	if (PHP_OS_FAMILY === 'Windows') {
		return 'IIS_IUSRS';
	}
	if (function_exists('posix_getpwnam')) {
		foreach (['www-data', 'apache', 'nginx', 'http', 'www', 'httpd'] as $sUser) {
			if (posix_getpwnam($sUser) !== false) {
				return $sUser;
			}
		}
	}

	return 'www-data';
}

$sEnv = 'production';
$sMode = null;
$aAdded = [];
$aRemoved = [];
$bBackup = false;
$sBackupDir = null;
$bClean = false;
$bAssumeYes = false;
$sWebUser = null;
foreach (array_slice($argv, 1) as $sArg) {
	if ($sArg === '--help' || $sArg === '-h') {
		echo USAGE;
		exit(0);
	} elseif ($sArg === '--check' || $sArg === '--fix') {
		if ($sMode !== null && $sMode !== $sArg) {
			fwrite(STDERR, "Choose either --check or --fix.\n");
			exit(2);
		}
		$sMode = $sArg;
	} elseif (str_starts_with($sArg, '--add=') || str_starts_with($sArg, '--remove=')) {
		$bAdd = str_starts_with($sArg, '--add=');
		$aIds = array_filter(array_map('trim', explode(',', substr($sArg, strpos($sArg, '=') + 1))), static fn ($sId) => $sId !== '');
		foreach ($aIds as $sId) {
			if (!preg_match(SensitiveParameters::ID_PATTERN, $sId)) {
				fwrite(STDERR, "Invalid parameter name: ".preg_replace('/[^\w=\-.\/]/', '?', $sId)."\n");
				exit(2);
			}
			if ($bAdd && in_array($sId, SensitiveParameters::NEVER_SENSITIVE, true)) {
				fwrite(STDERR, "This parameter cannot be classified as sensitive: $sId\n");
				exit(2);
			}
		}
		if ($aIds === []) {
			fwrite(STDERR, "No parameter given to ".($bAdd ? '--add' : '--remove')."\n");
			exit(2);
		}
		if ($bAdd) {
			$aAdded = array_merge($aAdded, $aIds);
		} else {
			$aRemoved = array_merge($aRemoved, $aIds);
		}
	} elseif ($sArg === '--clean') {
		$bClean = true;
	} elseif ($sArg === '--backup') {
		$bBackup = true;
	} elseif ($sArg === '--yes' || $sArg === '-y') {
		$bAssumeYes = true;
	} elseif (str_starts_with($sArg, '--backup-dir=')) {
		$sBackupDir = rtrim(substr($sArg, strlen('--backup-dir=')), '/\\');
		$bBackup = true;
	} elseif (str_starts_with($sArg, '--env=')) {
		$sEnv = substr($sArg, strlen('--env='));
	} elseif (str_starts_with($sArg, '--web-user=')) {
		$sWebUser = substr($sArg, strlen('--web-user='));
	} else {
		fwrite(STDERR, "Unknown option: ".preg_replace('/[^\w=\-.\/]/', '?', $sArg)."\nRun with --help to list the options.\n");
		exit(2);
	}
}
$sWebUser ??= DetectWebUser();
$aAdded = array_values(array_unique($aAdded));
$aRemoved = array_values(array_unique($aRemoved));
if (array_intersect($aAdded, $aRemoved) !== []) {
	fwrite(STDERR, "A parameter cannot be both added and removed.\n");
	exit(2);
}
if ($aAdded !== [] || $aRemoved !== [] || $bClean) {
	if ($sMode === '--check') {
		fwrite(STDERR, "--add, --remove and --clean modify files: they cannot be used with --check.\n");
		exit(2);
	}
	if ($aAdded !== [] || $aRemoved !== []) {
		// Changing the classification always goes with the reconciliation of the files
		$sMode = '--fix';
	} elseif ($sMode === null) {
		// --clean alone only cleans the classification overrides
		$sMode = '--clean';
	}
}
if ($sBackupDir !== null && (!(str_starts_with($sBackupDir, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $sBackupDir)) || !is_dir($sBackupDir) || !is_writable($sBackupDir))) {
	fwrite(STDERR, "--backup-dir must be the absolute path of an existing directory writable by the current user.\n");
	exit(2);
}
if (!preg_match('/^[A-Za-z0-9_\-]+$/D', $sEnv) || !preg_match('/^[A-Za-z0-9_.\\\\ -]+\$?$/D', $sWebUser)) {
	fwrite(STDERR, "Invalid environment name or web server identity\n");
	exit(2);
}

$sCommandPrefix = 'sudo php setup/validate-sensitive-config.php'.(($sEnv === 'production') ? '' : " --env=$sEnv");

try {
	$sConfigFile = APPCONF.$sEnv.'/config-itop.php';
	$oStore = SensitiveConfigStore::ForEnvironment($sEnv);

	if ($sMode === '--clean') {
		// Only the classification overrides are modified: parameters are not moved between the files
		$sLocalFile = $oStore->GetLocalFilePath();
		echo Colorize('iTop sensitive configuration', '1').", environment $sEnv\n";
		echo '  Classification overrides: '.$sLocalFile."\n";
		$sCurrent = is_file($sLocalFile) ? file_get_contents($sLocalFile) : false;
		if ($sCurrent === false) {
			PrintRows([MakeRow('OK', 'No classification overrides file to clean.')]);
			exit(0);
		}
		$oParameters = new SensitiveParameters((new Config(null, false))->GetSensitiveBaselineKeys($sLocalFile), $sCurrent);
		$aCleaned = $oParameters->CleanLocalContent($sCurrent);
		if ($aCleaned['content'] === $sCurrent) {
			PrintRows([MakeRow('OK', 'The classification overrides are already clean.')]);
			exit(0);
		}
		PrintTitle('Plan');
		PrintRows(array_merge(
			MakeCleanRows($aCleaned['normalized'], $aCleaned['removed']),
			[MakeRow('BACKUP', DescribeBackups($bBackup, $sBackupDir, 'the classification overrides'))]
		));
		if (!Confirm($bAssumeYes)) {
			Cancel();
		}
		PrintTitle('Result');
		if ($bBackup) {
			$sTargetDir = $sBackupDir ?? (is_dir(dirname($oStore->GetPath())) ? dirname($oStore->GetPath()) : dirname($sLocalFile));
			$sBackup = $sTargetDir.'/'.basename($sLocalFile).'.backup-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));
			SensitiveConfigReconciler::WritePrivateFile($sBackup, $sCurrent);
			PrintRows([MakeRow('BACKUP', $sBackup)]);
		}
		// Written in place to keep the ownership and permissions
		if (@file_put_contents($sLocalFile, $aCleaned['content'], LOCK_EX) === false) {
			throw new ConfigException('Could not write the classification overrides file', ['file' => $sLocalFile]);
		}
		PrintRows([MakeRow('OK', "Classification overrides cleaned. Run $sCommandPrefix --fix to move the parameters between the files.")]);
		exit(0);
	}

	PrintHeader($sEnv, $oStore, $sConfigFile);

	if (!$oStore->Exists()) {
		// The file is created by the setup: nothing can be checked nor reconciled without it
		echo "\n";
		PrintError('The sensitive configuration file does not exist: run the setup to create it.');
		exit(1);
	}

	if ($sMode === '--fix') {
		$oReconciler = new SensitiveConfigReconciler($sConfigFile, $oStore, $aAdded, $aRemoved, null, $bClean);
		$aPlanRows = [];
		if ($oReconciler->HasClassificationChanges()) {
			foreach ($aAdded as $sId) {
				$aPlanRows[] = MakeRow('CLASSIFY', 'Add it to the sensitive parameters (classification overrides)', $sId);
			}
			foreach ($aRemoved as $sId) {
				$aPlanRows[] = MakeRow('DECLASSIFY', 'Remove it from the sensitive parameters (classification overrides)', $sId);
			}
		} elseif ($aAdded !== [] || $aRemoved !== [] || $bClean) {
			$aPlanRows[] = MakeRow('INFO', 'The classification overrides already match the request.');
		}
		$aPlanRows = array_merge($aPlanRows, MakeCleanRows($oReconciler->GetNormalizedLines(), $oReconciler->GetCleanedLines()));
		foreach ($oReconciler->GetPlan() as $aStep) {
			$aPlanRows[] = MakePlanRow($aStep);
		}
		$aProblemRows = [];
		foreach ($oReconciler->GetErrors() as $sError) {
			$aProblemRows[] = MakeRow('ERROR', $sError);
		}
		foreach ($oReconciler->GetConflicts() as $sKey => $aHashes) {
			$aProblemRows[] = MakeRow('CONFLICT', 'Different values in both files: manual decision required', $sKey, "SHA256 standard={$aHashes['classic']}  sensitive={$aHashes['yaml']}");
		}
		if ($aProblemRows !== []) {
			PrintTitle('Problems');
			PrintRows($aProblemRows);
			if ($aPlanRows !== []) {
				PrintTitle('Plan');
				PrintRows($aPlanRows);
			}
			fwrite(STDERR, "\nNo files changed. Resolve errors and conflicts manually (keep a single value per parameter), then run --fix again.\n");
			exit(1);
		}
		$aPlanRows[] = MakeRow('FILES', "Normalize the sensitive configuration, then protect the sensitive files (owner root, group of $sWebUser, read-only)");
		$aPlanRows[] = MakeRow('BACKUP', DescribeBackups($bBackup, $sBackupDir, 'either file'.($oReconciler->HasClassificationChanges() ? ' or the classification overrides' : '')));
		PrintTitle('Plan');
		PrintRows($aPlanRows);
		if (!Confirm($bAssumeYes)) {
			Cancel();
		}
		PrintTitle('Result');
		$aResultRows = [];
		foreach ($oReconciler->Apply('APPLY', $bBackup, $sBackupDir) as $sBackup) {
			$aResultRows[] = MakeRow('BACKUP', $sBackup);
		}
		$aPermissionIssues = $oReconciler->FixPermissions($sWebUser);
		foreach ($aPermissionIssues as $sIssue) {
			$aResultRows[] = MakeRow('ERROR', $sIssue);
		}
		$aResultRows[] = ($aPermissionIssues === [])
			? MakeRow('OK', 'Files reconciled. '.($bBackup ? 'Protect the backup files, then run' : 'Run')." $sCommandPrefix --check to verify the result.")
			: MakeRow('WARNING', 'Files reconciled, but the permissions of the sensitive configuration must be fixed (see above).');
		PrintRows($aResultRows);
		exit($aPermissionIssues === [] ? 0 : 1);
	}

	$oDiagnostic = new SensitiveConfigDiagnostic($sConfigFile, $oStore, null, null, $sWebUser);
	$aFindings = $oDiagnostic->Run();
	$aPlan = $oDiagnostic->GetPlan();
	// Parameters to move are reported by the plan, with their explanation
	$aPlannedKeys = array_column($aPlan, 'key');
	$aFindingRows = [];
	$aCounts = [SensitiveConfigDiagnostic::SEVERITY_ERROR => 0, SensitiveConfigDiagnostic::SEVERITY_WARNING => 0];
	foreach ([SensitiveConfigDiagnostic::SEVERITY_ERROR, SensitiveConfigDiagnostic::SEVERITY_WARNING, SensitiveConfigDiagnostic::SEVERITY_INFO] as $sSeverity) {
		foreach ($aFindings as $aFinding) {
			$bCoveredByPlan = in_array($aFinding['code'], ['W_DUPLICATE', 'W_MISPLACED', 'W_ORPHAN'], true) && in_array($aFinding['key'], $aPlannedKeys, true);
			if ($aFinding['severity'] === $sSeverity && $aFinding['code'] !== 'E_STORE_MISSING' && !$bCoveredByPlan) {
				$aFindingRows[] = MakeFindingRow($aFinding);
				if (isset($aCounts[$sSeverity])) {
					$aCounts[$sSeverity]++;
				}
			}
		}
	}
	if ($aFindingRows !== []) {
		PrintTitle('Findings');
		PrintRows($aFindingRows);
	}
	if ($aPlan !== []) {
		PrintTitle('To reconcile (nothing is changed by --check)');
		PrintRows(array_map('MakePlanRow', $aPlan));
	}

	$aPlanActions = array_column($aPlan, 'action');
	$bHasConflict = in_array(SensitiveConfigDiagnostic::PLAN_CONFLICT, $aPlanActions, true);
	// Parameters still to be moved are read from the configuration file, but the check must report that an action is required
	$bHasPendingAction = $bHasConflict || in_array(SensitiveConfigDiagnostic::PLAN_MOVE, $aPlanActions, true);
	$bHasErrors = SensitiveConfigDiagnostic::HasErrors($aFindings);
	$aSummary = [];
	foreach ([SensitiveConfigDiagnostic::SEVERITY_ERROR => 'error', SensitiveConfigDiagnostic::SEVERITY_WARNING => 'warning'] as $sSeverity => $sLabel) {
		if ($aCounts[$sSeverity] > 0) {
			$aSummary[] = $aCounts[$sSeverity].' '.$sLabel.(($aCounts[$sSeverity] > 1) ? 's' : '');
		}
	}
	if ($aPlan !== []) {
		$aSummary[] = count($aPlan).' parameter'.((count($aPlan) > 1) ? 's' : '').' to reconcile';
	}
	echo "\n";
	if ($aSummary === [] && !$bHasErrors) {
		PrintRows([MakeRow('OK', 'No issue found.')]);
	} else {
		echo Colorize('Result: ', '1').implode(', ', $aSummary)."\n";
		if ($bHasConflict) {
			echo "Next step: keep a single value per conflicting parameter in one of the files, then run $sCommandPrefix --fix\n";
		} elseif ($aPlan !== [] || in_array(true, array_map(static fn ($sCode) => str_starts_with($sCode, 'W_PERMS'), array_column($aFindings, 'code')), true)) {
			echo "Next step: run $sCommandPrefix --fix\n";
		}
		if (array_intersect(['W_NEVER_SENSITIVE', 'W_LOCAL_SYNTAX'], array_column($aFindings, 'code')) !== []) {
			echo "To remove the lines without effect from data/sensitive.parameters.env.local: run $sCommandPrefix --clean\n";
		}
	}
	exit($bHasErrors || $bHasPendingAction ? 1 : 0);
} catch (Throwable $e) {
	// ConfigException messages never contain values (names, paths and line numbers only)
	if ($e instanceof ConfigException) {
		PrintError('E_STORE_INVALID: '.$e->getMessage());
	} else {
		PrintError('E_INTERNAL: unexpected '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());
	}
	exit(1);
}
