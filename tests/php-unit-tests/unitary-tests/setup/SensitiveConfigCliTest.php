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
	public function testNoBackupIsCreatedWithoutTheBackupOption(): void
	{
		[$iCode, $sOutput] = $this->RunCli(['--fix'], "APPLY\n");
		$this->assertContains($iCode, [0, 1]); // A non-root account must still remediate ownership.
		$this->assertStringContainsString('No backup will be created', $sOutput);
		$this->assertStringNotContainsString('BACKUP', $sOutput);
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
		$this->assertStringContainsString('[PLAN] classify', $sOutput);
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
	public function testAddKeysInsideAValue(): void
	{
		file_put_contents($this->sConfigFile, "<?php\n\$MySettings = ['db_pwd' => 'WITNESS_CLASSIC', 'encryption_key' => 'WITNESS_KEY', 'db_host' => 'localhost', 'db_user' => 'itop', 'db_name' => 'itop', 'db_subname' => ''];\n"
			."\$MyModuleSettings = ['test-nested' => ['providers' => ['Google' => ['keys' => ['id' => 'google_id', 'secret' => 'WITNESS_GOOGLE']], 'NoKeys' => ['enabled' => true]]]];\n\$MyModules = [];\n");
		[$iCode, $sOutput] = $this->RunCli(['--add=test-nested.providers[*][keys][secret]'], "APPLY\n");
		$this->assertContains($iCode, [0, 1]); // A non-root account must still remediate ownership.
		$this->assertStringContainsString('test-nested.providers[Google][keys][secret]', $sOutput, 'The plan names the concrete key');
		$this->assertStringContainsString('Files reconciled', $sOutput);
		$this->assertStringNotContainsString('WITNESS', $sOutput);
		$this->assertSame('WITNESS_GOOGLE', (new SensitiveConfigStore($this->sYamlPath))->GetRawValues()['test-nested.providers[Google][keys][secret]']);
		$this->assertSame(
			['Google' => ['keys' => ['id' => 'google_id']], 'NoKeys' => ['enabled' => true]],
			(new ClassicConfigFile(file_get_contents($this->sConfigFile)))->Get('test-nested.providers')
		);
		$this->assertStringContainsString("+test-nested.providers[*][keys][secret]\n", file_get_contents(SensitiveParameters::GetDefaultLocalFilePath()));
	}

	/** @since 3.2.5 N°10293 */
	public function testAddInvalidKeyInsideAValueIsRefused(): void
	{
		$sLocalBefore = file_get_contents(SensitiveParameters::GetDefaultLocalFilePath());
		foreach (['--add=test-nested.settings[api_key', '--add=test-nested.settings[]', "--remove=test-nested.settings['api_key']"] as $sOption) {
			[$iCode, $sOutput] = $this->RunCli([$sOption]);
			$this->assertSame(2, $iCode, $sOption);
			$this->assertStringContainsString('Invalid parameter name', $sOutput);
		}
		$this->assertSame($sLocalBefore, file_get_contents(SensitiveParameters::GetDefaultLocalFilePath()));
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
		$this->assertStringContainsString('[CONFLICT] db_pwd SHA256', $sOutput);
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
		$this->assertStringContainsString('[PLAN] CONFLICT db_pwd', $sOutput);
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
