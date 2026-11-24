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
 * N°10293 - Consistency check of the sensitive configuration (read only).
 * Usage: php setup/validate-sensitive-config.php [--check] [--env=<env>] [--help]
 * Exit codes: 0 = no error, 1 = at least one error, 2 = invalid usage
 */

use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigDiagnostic;
use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;

require_once __DIR__.'/../approot.inc.php';
require_once APPROOT.'core/config.class.inc.php';

const USAGE = "Usage: php setup/validate-sensitive-config.php [--check] [--env=<env>] [--help]\n"
	."  --check      Read-only consistency check (default)\n"
	."  --env=<env>  iTop environment (default: production)\n"
	."  --help       Display this help\n"
	."Exit codes: 0 = no error, 1 = at least one error, 2 = invalid usage\n"
	."Run it as the web server user to check the permissions as seen by iTop (e.g. sudo -u www-data php ...).\n";

$sEnv = 'production';
foreach (array_slice($argv, 1) as $sArg) {
	if ($sArg === '--help' || $sArg === '-h') {
		echo USAGE;
		exit(0);
	} elseif ($sArg === '--check') {
		continue;
	} elseif (str_starts_with($sArg, '--env=')) {
		$sEnv = substr($sArg, strlen('--env='));
	} else {
		fwrite(STDERR, "Unknown option: ".preg_replace('/[^\w=\-.\/]/', '?', $sArg)."\n".USAGE);
		exit(2);
	}
}
if (!preg_match('/^[A-Za-z0-9_\-]+$/', $sEnv)) {
	fwrite(STDERR, "Invalid environment name\n");
	exit(2);
}

try {
	$sConfigFile = APPCONF.$sEnv.'/config-itop.php';
	$oStore = SensitiveConfigStore::ForEnvironment($sEnv);
	echo "[INFO] STATUS: environment=$sEnv, store=".$oStore->GetPath().', active='.($oStore->IsActive() ? 'yes' : 'no')."\n";

	$oDiagnostic = new SensitiveConfigDiagnostic($sConfigFile, $oStore);
	$aFindings = $oDiagnostic->Run();
	foreach ($aFindings as $aFinding) {
		$sKey = ($aFinding['key'] === '') ? '' : ' '.$aFinding['key'];
		echo "[{$aFinding['severity']}] {$aFinding['code']}$sKey: {$aFinding['message']}\n";
	}
	foreach ($oDiagnostic->GetPlan() as $aStep) {
		echo "[PLAN] {$aStep['action']} {$aStep['key']}\n";
	}
	if (count($oDiagnostic->GetPlan()) > 0) {
		echo "[INFO] PLAN_NOT_APPLIED: the reconciliation plan is informative only, CONFLICT entries require an explicit decision\n";
	}
	exit(SensitiveConfigDiagnostic::HasErrors($aFindings) ? 1 : 0);
} catch (Throwable $e) {
	// ConfigException messages never contain values (names, paths and line numbers only)
	if ($e instanceof ConfigException) {
		echo '[ERROR] E_STORE_INVALID: '.$e->getMessage()."\n";
	} else {
		echo '[ERROR] E_INTERNAL: unexpected '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine()."\n";
	}
	exit(1);
}
