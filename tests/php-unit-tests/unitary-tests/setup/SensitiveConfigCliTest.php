<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Setup;

use Combodo\iTop\Core\Config\Sensitive\ClassicConfigFile;
use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;
use Combodo\iTop\Core\Config\Sensitive\SensitiveParameters;
use Combodo\iTop\Test\UnitTest\Core\SensitiveConfig\SensitiveConfigLocalFileTrait;
use DBBackup;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

require_once dirname(__DIR__).'/core/SensitiveConfig/SensitiveConfigLocalFileTrait.php';

/** @since 3.2.5 N°10293 */
class SensitiveConfigCliTest extends TestCase
{
	use SensitiveConfigLocalFileTrait;

	/** @since 3.2.5 N°10293 */
	private string $sEnvironment;
	/** @since 3.2.5 N°10293 */
	private string $sRoot;
	/** @since 3.2.5 N°10293 */
	private string $sConfigFile;
	/** @since 3.2.5 N°10293 */
	private string $sYamlPath;

	/** @since 3.2.5 N°10293 */
	protected function setUp(): void
	{
		parent::setUp();
		require_once dirname(__DIR__, 4).'/approot.inc.php';
		require_once APPROOT.'core/config.class.inc.php';
		$this->sEnvironment = 'fix-test-'.bin2hex(random_bytes(6));
		$this->sRoot = sys_get_temp_dir().'/itop-cli-'.$this->sEnvironment;
		$this->sConfigFile = APPCONF.$this->sEnvironment.'/config-itop.php';
		$this->sYamlPath = $this->sRoot.'/'.$this->sEnvironment.'/'.SensitiveConfigStore::FILE_NAME;
		mkdir(dirname($this->sConfigFile), 0700);
		mkdir(dirname($this->sYamlPath), 0700, true);
		file_put_contents($this->sConfigFile, "<?php\n\$MySettings = ['db_pwd' => 'WITNESS_CLASSIC', 'encryption_key' => 'WITNESS_KEY', 'db_host' => 'localhost', 'db_user' => 'itop', 'db_name' => 'itop', 'db_subname' => ''];\n\$MyModuleSettings = [];\n\$MyModules = [];\n");
		file_put_contents($this->sYamlPath, '');
		$this->SetInstanceSensitiveConfigPath($this->sRoot);
	}

	/** @since 3.2.5 N°10293 */
	protected function tearDown(): void
	{
		$this->RestoreInstanceLocalFile();
		foreach ([dirname($this->sConfigFile), dirname($this->sYamlPath)] as $sDirectory) {
			foreach (scandir($sDirectory) as $sFile) {
				if ($sFile !== '.' && $sFile !== '..') {
					unlink($sDirectory.'/'.$sFile);
				}
			}
			rmdir($sDirectory);
		}
		rmdir($this->sRoot);
		parent::tearDown();
	}

	/** @since 3.2.5 N°10293 */
	public function testFixAppliesOnlyAfterConfirmation(): void
	{
		[$iCode, $sOutput] = $this->RunCli(['--fix', '--backup'], "APPLY\n");
		$this->assertContains($iCode, [0, 1]); // A non-root account must still remediate ownership.
		$this->assertStringContainsString('Type APPLY', $sOutput);
		$this->assertStringContainsString('Files reconciled', $sOutput);
		$this->assertStringNotContainsString('WITNESS', $sOutput);
		$this->assertSame([], (new ClassicConfigFile(file_get_contents($this->sConfigFile)))->GetKeys());
		$this->assertSame('WITNESS_CLASSIC', (new SensitiveConfigStore($this->sYamlPath))->GetRawValues()['db_pwd']);
		// Every backup is created next to the sensitive values, none next to the configuration file
		$this->assertSame([], glob($this->sConfigFile.'.backup-*'));
		$this->assertCount(1, glob(dirname($this->sYamlPath).'/config-itop.php.backup-*'));
		$this->assertCount(1, glob($this->sYamlPath.'.backup-*'));
	}

	/** @since 3.2.5 N°10293 */
	public function testBackupDirSelectsTheBackupLocation(): void
	{
		$sBackupDir = $this->sRoot.'/custom-backups';
		mkdir($sBackupDir, 0700);
		try {
			[$iCode, $sOutput] = $this->RunCli(['--fix', '--backup-dir='.$sBackupDir], "APPLY\n");
			$this->assertContains($iCode, [0, 1]); // A non-root account must still remediate ownership.
			$this->assertStringContainsString("in $sBackupDir", $sOutput);
			$this->assertCount(1, glob($sBackupDir.'/config-itop.php.backup-*'));
			$this->assertCount(1, glob($sBackupDir.'/'.SensitiveConfigStore::FILE_NAME.'.backup-*'));
			$this->assertSame([], glob(dirname($this->sYamlPath).'/*.backup-*'));
		} finally {
			array_map('unlink', glob($sBackupDir.'/*'));
			rmdir($sBackupDir);
		}
	}

	/** @since 3.2.5 N°10293 */
	public function testBackupDirMustBeAnExistingAbsoluteDirectory(): void
	{
		foreach (['relative/dir', $this->sRoot.'/missing'] as $sBackupDir) {
			[$iCode, $sOutput] = $this->RunCli(['--fix', '--backup-dir='.$sBackupDir], "APPLY\n");
			$this->assertSame(2, $iCode);
			$this->assertStringContainsString('--backup-dir must be', $sOutput);
			$this->assertStringNotContainsString('Type APPLY', $sOutput);
		}
	}

	/** @since 3.2.5 N°10293 */
	public function testNoBackupIsCreatedWithoutTheBackupOption(): void
	{
		[$iCode, $sOutput] = $this->RunCli(['--fix'], "APPLY\n");
		$this->assertContains($iCode, [0, 1]); // A non-root account must still remediate ownership.
		$this->assertStringContainsString('No backup (use --backup', $sOutput);
		$this->assertStringNotContainsString('.backup-', $sOutput);
		$this->assertSame([], (new ClassicConfigFile(file_get_contents($this->sConfigFile)))->GetKeys());
		$this->assertSame([], glob($this->sConfigFile.'.backup-*'));
		$this->assertSame([], glob($this->sYamlPath.'.backup-*'));
	}

	/** @since 3.2.5 N°10293 */
	public function testAddAndRemoveUpdateTheClassificationAndReconcileTheFiles(): void
	{
		file_put_contents($this->sConfigFile, "<?php\n\$MySettings = ['db_pwd' => 'WITNESS_CLASSIC', 'encryption_key' => 'WITNESS_KEY', 'db_host' => 'localhost', 'db_user' => 'itop', 'db_name' => 'itop', 'db_subname' => '', 'app_icon_url' => 'https://example.com/icon.png'];\n\$MyModuleSettings = [];\n\$MyModules = [];\n");
		file_put_contents($this->sYamlPath, '');
		[$iCode, $sOutput] = $this->RunCli(['--add=app_icon_url', '--remove=db_tls.ca', '--backup'], "APPLY\n");
		$this->assertContains($iCode, [0, 1]); // A non-root account must still remediate ownership.
		$this->assertStringContainsString('CLASSIFY', $sOutput);
		$this->assertStringContainsString('Files reconciled', $sOutput);
		$this->assertStringNotContainsString('WITNESS', $sOutput);
		$this->assertSame('https://example.com/icon.png', (new SensitiveConfigStore($this->sYamlPath))->GetRawValues()['app_icon_url']);
		$this->assertNotContains('app_icon_url', (new ClassicConfigFile(file_get_contents($this->sConfigFile)))->GetKeys());
		$sLocal = file_get_contents(SensitiveParameters::GetDefaultLocalFilePath());
		$this->assertStringContainsString("+app_icon_url\n", $sLocal);
		$this->assertStringContainsString("-db_tls.ca\n", $sLocal);
		$this->assertSame([], glob(SensitiveParameters::GetDefaultLocalFilePath().'.backup-*'));
		$this->assertCount(1, glob(dirname($this->sYamlPath).'/'.SensitiveParameters::LOCAL_FILE_NAME.'.backup-*'));
	}

	/** @since 3.2.5 N°10293 */
	public function testAddAndRemoveCannotBeCombinedWithCheckNorContradict(): void
	{
		$sLocalBefore = file_get_contents(SensitiveParameters::GetDefaultLocalFilePath());
		[$iCode] = $this->RunCli(['--check', '--add=app_icon_url']);
		$this->assertSame(2, $iCode);
		[$iCode] = $this->RunCli(['--add=app_icon_url', '--remove=app_icon_url']);
		$this->assertSame(2, $iCode);
		[$iCode] = $this->RunCli(['--add=bad name']);
		$this->assertSame(2, $iCode);
		$this->assertSame($sLocalBefore, file_get_contents(SensitiveParameters::GetDefaultLocalFilePath()));
	}

	/** @since 3.2.5 N°10293 */
	public function testCleanOnlyCleansTheOverridesAndMovesNothing(): void
	{
		$sLocalFile = SensitiveParameters::GetDefaultLocalFilePath();
		// The first line selects the store of the test. csv_import_charsets can never be sensitive: its line is dropped
		file_put_contents($sLocalFile, SensitiveParameters::CONFIG_PATH_KEY.'='.$this->sRoot."\n# kept\n+access_mode\n+app_icon_url\n+app_icon_url\n-db_pwd\n-not_a_default\napp_root_url\n+csv_import_charsets\n");
		$sConfigBefore = file_get_contents($this->sConfigFile);
		[$iCode, $sOutput] = $this->RunCli(['--clean', '--backup'], "APPLY\n");
		$this->assertSame(0, $iCode);
		$this->assertStringContainsString('Line 3: drop the line', $sOutput);
		$this->assertStringContainsString('never sensitive', $sOutput);
		$this->assertStringContainsString('Line 8: add the missing +', $sOutput);
		$this->assertStringContainsString('Line 9: drop the line', $sOutput);
		$this->assertStringContainsString('Classification overrides cleaned', $sOutput);
		$this->assertStringNotContainsString('Files reconciled', $sOutput);
		$this->assertStringNotContainsString('WITNESS', $sOutput);
		$this->assertSame(SensitiveParameters::CONFIG_PATH_KEY.'='.$this->sRoot."\n# kept\n+app_icon_url\n-db_pwd\n+app_root_url\n", file_get_contents($sLocalFile));
		$this->assertCount(1, glob(dirname($this->sYamlPath).'/'.SensitiveParameters::LOCAL_FILE_NAME.'.backup-*'));
		// Nothing is moved between the configuration files
		$this->assertSame($sConfigBefore, file_get_contents($this->sConfigFile));
		$this->assertSame([], (new SensitiveConfigStore($this->sYamlPath))->GetRawValues());

		[$iCode, $sOutput] = $this->RunCli(['--clean']);
		$this->assertSame(0, $iCode);
		$this->assertStringContainsString('already clean', $sOutput);
		[$iCode] = $this->RunCli(['--check', '--clean']);
		$this->assertSame(2, $iCode);
	}

	/** @since 3.2.5 N°10293 */
	public function testYesSkipsTheConfirmation(): void
	{
		[$iCode, $sOutput] = $this->RunCli(['--fix', '--yes']);
		$this->assertContains($iCode, [0, 1]); // A non-root account must still remediate ownership.
		$this->assertStringNotContainsString('Type APPLY', $sOutput);
		$this->assertStringContainsString('Files reconciled', $sOutput);
		$this->assertSame([], (new ClassicConfigFile(file_get_contents($this->sConfigFile)))->GetKeys());
	}

	/** @since 3.2.5 N°10293 */
	public function testCheckExplainsWhatToReconcileAndTheNextStep(): void
	{
		[$iCode, $sOutput] = $this->RunCli([]);
		$this->assertSame(1, $iCode);
		$this->assertMatchesRegularExpression('/MOVE\s+db_pwd\s+Move to the sensitive configuration/', $sOutput);
		$this->assertStringContainsString('Next step: run sudo php setup/validate-sensitive-config.php', $sOutput);
		$this->assertStringNotContainsString('WITNESS', $sOutput);
	}

	/** @since 3.2.5 N°10293 */
	public function testCancellationLeavesFilesUnchanged(): void
	{
		$sBefore = file_get_contents($this->sConfigFile);
		[$iCode, $sOutput] = $this->RunCli(['--fix'], "NO\n");
		$this->assertSame(1, $iCode);
		$this->assertStringContainsString('Cancelled', $sOutput);
		$this->assertSame($sBefore, file_get_contents($this->sConfigFile));
		$this->assertSame('', file_get_contents($this->sYamlPath));
		$this->assertSame([], glob($this->sConfigFile.'.backup-*'));
	}

	/** @since 3.2.5 N°10293 */
	public function testConflictsCannotBeAutomaticallyResolved(): void
	{
		file_put_contents($this->sYamlPath, "db_pwd: WITNESS_YAML\n");
		$sBefore = file_get_contents($this->sConfigFile);
		[$iCode, $sOutput] = $this->RunCli(['--fix'], "APPLY\n");
		$this->assertSame(1, $iCode);
		$this->assertStringContainsString('SHA256 standard=', $sOutput);
		$this->assertStringNotContainsString('WITNESS', $sOutput);
		$this->assertStringNotContainsString('Type APPLY', $sOutput);
		$this->assertSame($sBefore, file_get_contents($this->sConfigFile));
		$this->assertSame("db_pwd: WITNESS_YAML\n", file_get_contents($this->sYamlPath));
	}

	/** @since 3.2.5 N°10293 */
	public function testCheckRemainsReadOnlyAndModesAreExclusive(): void
	{
		$sBefore = file_get_contents($this->sConfigFile);
		[$iCode] = $this->RunCli(['--check']);
		$this->assertSame(1, $iCode);
		$this->assertSame($sBefore, file_get_contents($this->sConfigFile));
		$this->assertSame('', file_get_contents($this->sYamlPath));
		[$iCode] = $this->RunCli(['--check', '--fix']);
		$this->assertSame(2, $iCode);
	}

	/** @since 3.2.5 N°10293 */
	public function testCheckReturnsNonZeroForAConflictWithoutMissingValues(): void
	{
		file_put_contents($this->sYamlPath, "db_pwd: WITNESS_YAML\nencryption_key: WITNESS_KEY\n");
		[$iCode, $sOutput] = $this->RunCli(['--check']);
		$this->assertSame(1, $iCode);
		$this->assertMatchesRegularExpression('/CONFLICT\s+db_pwd/', $sOutput);
	}

	/** @since 3.2.5 N°10293 */
	public function testReconciliationBackupsAreExcludedFromApplicationBackups(): void
	{
		require_once APPROOT.'setup/backup.class.inc.php';
		$oBackup = (new ReflectionClass(DBBackup::class))->newInstanceWithoutConstructor();
		$oMethod = new ReflectionMethod(DBBackup::class, 'IsSensitiveConfigFile');
		$oMethod->setAccessible(true);
		foreach ([dirname($this->sYamlPath).'/config-itop.php.backup-20261130-120000', $this->sYamlPath.'.backup-20261130-120000', dirname($this->sYamlPath).'/'.SensitiveParameters::LOCAL_FILE_NAME.'.backup-20261130-120000', dirname($this->sConfigFile).'/.itop-config-example'] as $sPath) {
			$this->assertTrue($oMethod->invoke($oBackup, $sPath));
		}
	}

	/** @return array{int, string} @since 3.2.5 N°10293 */
	private function RunCli(array $aOptions, string $sInput = ''): array
	{
		$aEnvironment = getenv();
		$oProcess = proc_open(
			[PHP_BINARY, APPROOT.'setup/validate-sensitive-config.php', '--env='.$this->sEnvironment, ...$aOptions],
			[0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]],
			$aPipes,
			APPROOT,
			$aEnvironment
		);
		$this->assertIsResource($oProcess);
		if ($sInput !== '') {
			fwrite($aPipes[0], $sInput);
		}
		fclose($aPipes[0]);
		$sOutput = stream_get_contents($aPipes[1]);
		fclose($aPipes[1]);

		return [proc_close($oProcess), $sOutput];
	}
}
