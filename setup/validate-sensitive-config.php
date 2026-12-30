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
 * Usage: php setup/validate-sensitive-config.php [--check|--fix] [--add=<parameters>] [--remove=<parameters>] [--clean] [--env=<env>] [--help]
 * Exit codes: 0 = no error, 1 = at least one error, 2 = invalid usage
 */

use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigDiagnostic;
use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigReconciler;
use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;
use Combodo\iTop\Core\Config\Sensitive\SensitiveParameters;

require_once __DIR__.'/../approot.inc.php';
require_once APPROOT.'core/config.class.inc.php';

const USAGE = "Usage: php setup/validate-sensitive-config.php [--check|--fix] [--add=<parameters>] [--remove=<parameters>] [--clean] [--backup] [--backup-dir=<path>] [--env=<env>] [--web-user=<user>] [--help]\n"
	."  --check      Read-only consistency check (default)\n"
	."  --fix        Reconcile files after a plan and an explicit APPLY confirmation\n"
	."  --add=<parameters>     Classify parameters as sensitive (comma separated, repeatable): writes +<parameter> in data/sensitive.parameters.env.local,\n"
	."                         then reconciles the files like --fix\n"
	."  --remove=<parameters>  Declassify parameters (comma separated, repeatable): writes -<parameter> in the same file, then reconciles like --fix\n"
	."  --clean      Clean data/sensitive.parameters.env.local only, without moving any parameter: drops the lines that have no effect (invalid, duplicated,\n"
	."               or about a parameter that can never be sensitive, is already sensitive by default or is not sensitive by default) and adds the\n"
	."               missing + before the parameters. Combined with --fix, --add or --remove, the files are also reconciled\n"
	."  --backup     Create private timestamped backups of the files before replacing them (none by default)\n"
	."  --backup-dir=<path>  Directory of the backups, implies --backup: absolute path of an existing directory writable by the system administrator\n"
	."               (default: the directory of the sensitive configuration file). Protect it: the backups contain the original values\n"
	."  --env=<env>  iTop environment (default: production)\n"
	."  --web-user=<user>  Web server identity for file permissions (default: www-data or IIS_IUSRS)\n"
	."  --help       Display this help\n"
	."Exit codes: 0 = no error, 1 = at least one error, 2 = invalid usage\n"
	."ITOP_SENSITIVE_CONFIG_PATH=<absolute path> in data/sensitive.parameters.env.local selects the root directory (default: conf/);\n"
	."the environment subdirectory is always appended.\n"
	."Run this tool as root (or as the system administrator). --check can also be run as the web server user.\n"
	."Conflicting values require manual arbitration; --fix never selects a value automatically.\n";

/**
 * Applies an ANSI style, only when the output is a terminal (never in a pipe or a log) and NO_COLOR is not set
 */
function Colorize(string $sText, string $sStyle): string
{
	static $bColor = null;
	$bColor ??= function_exists('posix_isatty') && posix_isatty(STDOUT) && (getenv('NO_COLOR') === false);

	return $bColor ? "\033[{$sStyle}m$sText\033[0m" : $sText;
}

function ColorizeName(string $sName): string
{
	return Colorize($sName, '1;36');
}

/**
 * Prints a line, in red when it is an error
 */
function PrintLine(string $sLine): void
{
	echo str_starts_with($sLine, '[ERROR]') ? Colorize($sLine, '31') : $sLine, "\n";
}

/**
 * Prints the plan of the cleaning of the classification overrides
 *
 * @param array<int, array{line: int, id: string}> $aNormalized
 * @param array<int, array{line: int, id: string, reason: string}> $aRemoved
 */
function PrintCleanPlan(array $aNormalized, array $aRemoved): void
{
	foreach ($aNormalized as $aLine) {
		echo "[PLAN] add the missing + on line {$aLine['line']} of the classification overrides: ".ColorizeName($aLine['id'])."\n";
	}
	foreach ($aRemoved as $aLine) {
		// The content of an invalid line is never displayed
		echo "[PLAN] drop line {$aLine['line']} of the classification overrides: ".(($aLine['id'] === '') ? '' : ColorizeName($aLine['id']).', ').str_replace('_', ' ', $aLine['reason'])."\n";
	}
}

$sEnv = 'production';
$sMode = null;
$aAdded = [];
$aRemoved = [];
$bBackup = false;
$sBackupDir = null;
$bClean = false;
$sWebUser = PHP_OS_FAMILY === 'Windows' ? 'IIS_IUSRS' : 'www-data';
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
	} elseif (str_starts_with($sArg, '--backup-dir=')) {
		$sBackupDir = rtrim(substr($sArg, strlen('--backup-dir=')), '/\\');
		$bBackup = true;
	} elseif (str_starts_with($sArg, '--env=')) {
		$sEnv = substr($sArg, strlen('--env='));
	} elseif (str_starts_with($sArg, '--web-user=')) {
		$sWebUser = substr($sArg, strlen('--web-user='));
	} else {
		fwrite(STDERR, "Unknown option: ".preg_replace('/[^\w=\-.\/]/', '?', $sArg)."\n".USAGE);
		exit(2);
	}
}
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

try {
	$sConfigFile = APPCONF.$sEnv.'/config-itop.php';
	$oStore = SensitiveConfigStore::ForEnvironment($sEnv);

	if ($sMode === '--clean') {
		// Only the classification overrides are modified: parameters are not moved between the files
		$sLocalFile = $oStore->GetLocalFilePath();
		$sCurrent = is_file($sLocalFile) ? file_get_contents($sLocalFile) : false;
		if ($sCurrent === false) {
			echo "[INFO] No classification overrides file to clean.\n";
			exit(0);
		}
		$oParameters = new SensitiveParameters((new Config(null, false))->GetSensitiveBaselineKeys($sLocalFile), $sCurrent);
		$aCleaned = $oParameters->CleanLocalContent($sCurrent);
		if ($aCleaned['content'] === $sCurrent) {
			echo "[INFO] The classification overrides are already clean.\n";
			exit(0);
		}
		PrintCleanPlan($aCleaned['normalized'], $aCleaned['removed']);
		echo $bBackup ? "[PLAN] Create a private timestamped backup of the classification overrides before replacing it".($sBackupDir === null ? '' : " in $sBackupDir").".\n" : "[PLAN] No backup will be created (use --backup to create it).\n";
		echo "Type APPLY to confirm: ";
		$sConfirmation = fgets(STDIN);
		if ($sConfirmation === false || trim($sConfirmation) !== 'APPLY') {
			fwrite(STDERR, "Cancelled; no files changed.\n");
			exit(1);
		}
		if ($bBackup) {
			$sTargetDir = $sBackupDir ?? (is_dir(dirname($oStore->GetPath())) ? dirname($oStore->GetPath()) : dirname($sLocalFile));
			$sBackup = $sTargetDir.'/'.basename($sLocalFile).'.backup-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));
			SensitiveConfigReconciler::WritePrivateFile($sBackup, $sCurrent);
			echo "[INFO] BACKUP $sBackup\n";
		}
		// Written in place to keep the ownership and permissions
		if (@file_put_contents($sLocalFile, $aCleaned['content'], LOCK_EX) === false) {
			throw new ConfigException('Could not write the classification overrides file', ['file' => $sLocalFile]);
		}
		echo "[INFO] Classification overrides cleaned. Run --fix to move the parameters between the files.\n";
		exit(0);
	}

	PrintLine(($oStore->Exists() ? '[INFO]' : '[ERROR]')." STATUS: environment=$sEnv, store=".$oStore->GetPath().($oStore->Exists() ? '' : ', missing file'));

	if (!$oStore->Exists()) {
		// The file is created by the setup: nothing can be checked nor reconciled without it
		exit(1);
	}

	if ($sMode === '--fix') {
		$oReconciler = new SensitiveConfigReconciler($sConfigFile, $oStore, $aAdded, $aRemoved, null, $bClean);
		if ($oReconciler->HasClassificationChanges()) {
			foreach ($aAdded as $sId) {
				echo '[PLAN] classify '.ColorizeName($sId)." as sensitive in the classification overrides\n";
			}
			foreach ($aRemoved as $sId) {
				echo '[PLAN] declassify '.ColorizeName($sId)." in the classification overrides\n";
			}
		} elseif ($aAdded !== [] || $aRemoved !== [] || $bClean) {
			echo "[INFO] The classification overrides already match the request.\n";
		}
		PrintCleanPlan($oReconciler->GetNormalizedLines(), $oReconciler->GetCleanedLines());
		foreach ($oReconciler->GetPlan() as $aStep) {
			echo "[PLAN] {$aStep['action']} ".ColorizeName($aStep['key']).' -> '.(($aStep['target'] === 'yaml') ? 'sensitive configuration' : 'standard configuration')."\n";
		}
		foreach ($oReconciler->GetErrors() as $sError) {
			PrintLine('[ERROR] '.$sError);
		}
		foreach ($oReconciler->GetConflicts() as $sKey => $aHashes) {
			echo "[CONFLICT] $sKey SHA256 classic={$aHashes['classic']} YAML={$aHashes['yaml']}\n";
		}
		if ($oReconciler->GetErrors() !== [] || $oReconciler->GetConflicts() !== []) {
			fwrite(STDERR, "No files changed. Resolve errors and conflicts manually, then run --fix again.\n");
			exit(1);
		}
		echo "[PLAN] Normalize YAML and apply read-only file permissions.\n";
		echo $bBackup
			? "[PLAN] Create private timestamped backups".($sBackupDir === null ? '' : " in $sBackupDir")." before replacing either file".($oReconciler->HasClassificationChanges() ? ' or the classification overrides' : '; classification files remain unchanged').".\n"
			: "[PLAN] No backup will be created (use --backup to create them).\n";
		echo "Type APPLY to confirm: ";
		$sConfirmation = fgets(STDIN);
		if ($sConfirmation === false || trim($sConfirmation) !== 'APPLY') {
			fwrite(STDERR, "Cancelled; no files changed.\n");
			exit(1);
		}
		foreach ($oReconciler->Apply('APPLY', $bBackup, $sBackupDir) as $sBackup) {
			echo "[INFO] BACKUP $sBackup\n";
		}
		$aPermissionIssues = $oReconciler->FixPermissions($sWebUser);
		foreach ($aPermissionIssues as $sIssue) {
			PrintLine('[ERROR] '.$sIssue);
		}
		echo "[INFO] Files reconciled. ".($bBackup ? 'Protect the backup files, then run' : 'Run')." --check to verify the result.\n";
		exit($aPermissionIssues === [] ? 0 : 1);
	}

	$oDiagnostic = new SensitiveConfigDiagnostic($sConfigFile, $oStore, null, null, $sWebUser);
	$aFindings = $oDiagnostic->Run();
	foreach ($aFindings as $aFinding) {
		if ($aFinding['code'] === 'E_STORE_MISSING') {
			// Already reported by the STATUS line
			continue;
		}
		$sKey = ($aFinding['key'] === '') ? '' : ' '.$aFinding['key'];
		PrintLine("[{$aFinding['severity']}] {$aFinding['code']}$sKey: {$aFinding['message']}");
	}
	foreach ($oDiagnostic->GetPlan() as $aStep) {
		echo "[PLAN] {$aStep['action']} ".ColorizeName($aStep['key'])."\n";
	}
	if (count($oDiagnostic->GetPlan()) > 0) {
		echo "[INFO] PLAN_NOT_APPLIED: the reconciliation plan is informative only, CONFLICT entries require an explicit decision\n";
	}
	// Parameters still to be moved are read from the configuration file, but the check must report that an action is required
	$aPlanActions = array_column($oDiagnostic->GetPlan(), 'action');
	$bHasPendingAction = in_array(SensitiveConfigDiagnostic::PLAN_CONFLICT, $aPlanActions, true) || in_array(SensitiveConfigDiagnostic::PLAN_MOVE, $aPlanActions, true);
	exit(SensitiveConfigDiagnostic::HasErrors($aFindings) || $bHasPendingAction ? 1 : 0);
} catch (Throwable $e) {
	// ConfigException messages never contain values (names, paths and line numbers only)
	if ($e instanceof ConfigException) {
		PrintLine('[ERROR] E_STORE_INVALID: '.$e->getMessage());
	} else {
		PrintLine('[ERROR] E_INTERNAL: unexpected '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());
	}
	exit(1);
}
