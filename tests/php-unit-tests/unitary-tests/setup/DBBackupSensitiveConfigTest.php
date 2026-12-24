<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Setup;

use Combodo\iTop\Core\Config\Sensitive\SensitiveParameters;
use Combodo\iTop\Test\UnitTest\Core\SensitiveConfig\SensitiveConfigLocalFileTrait;
use Combodo\iTop\Test\UnitTest\ItopTestCase;
use DBBackup;
use ReflectionClass;

require_once dirname(__DIR__).'/core/SensitiveConfig/SensitiveConfigLocalFileTrait.php';

/**
 * N°10293: the sensitive store must never be part of an iTop backup
 */
class DBBackupSensitiveConfigTest extends ItopTestCase
{
	use SensitiveConfigLocalFileTrait;

	private string $sDir;

	protected function setUp(): void
	{
		parent::setUp();
		$this->RequireOnceItopFile('setup/setuputils.class.inc.php');
		$this->RequireOnceItopFile('setup/backup.class.inc.php');
		$this->sDir = sys_get_temp_dir().'/itop-backup-sensitive-'.bin2hex(random_bytes(6));
		mkdir($this->sDir.'/src/conf/production', 0700, true);
		mkdir($this->sDir.'/src/conf/test', 0700, true);
		file_put_contents($this->sDir.'/src/conf/production/config-itop.php', '<?php');
		file_put_contents($this->sDir.'/src/conf/production/sensitive-config-itop.yml', 'db_pwd: secret');
		file_put_contents($this->sDir.'/src/conf/test/sensitive-config-itop.yml', 'db_pwd: secret');
		symlink($this->sDir.'/src/conf/production/sensitive-config-itop.yml', $this->sDir.'/src/conf/alias.txt');
	}

	protected function tearDown(): void
	{
		$this->RestoreInstanceLocalFile();
		exec('rm -rf '.escapeshellarg($this->sDir));
		parent::tearDown();
	}

	private function GetBackup(): DBBackup
	{
		return (new ReflectionClass(DBBackup::class))->newInstanceWithoutConstructor();
	}

	public function testSensitiveFileIsDetectedByNameAndRealPath(): void
	{
		$oBackup = $this->GetBackup();
		$this->assertTrue($this->InvokeNonPublicMethod(DBBackup::class, 'IsSensitiveConfigFile', $oBackup, [$this->sDir.'/src/conf/production/sensitive-config-itop.yml']));
		$this->assertTrue($this->InvokeNonPublicMethod(DBBackup::class, 'IsSensitiveConfigFile', $oBackup, [$this->sDir.'/src/conf/alias.txt']));
		$this->assertFalse($this->InvokeNonPublicMethod(DBBackup::class, 'IsSensitiveConfigFile', $oBackup, [$this->sDir.'/src/conf/production/config-itop.php']));
	}

	public function testCopiedDirectoryIsPurged(): void
	{
		$oBackup = $this->GetBackup();
		\SetupUtils::copydir($this->sDir.'/src/conf', $this->sDir.'/copy/conf');
		$this->InvokeNonPublicMethod(DBBackup::class, 'PurgeSensitiveConfigFiles', $oBackup, [$this->sDir.'/src/conf', $this->sDir.'/copy/conf']);

		$this->assertFileExists($this->sDir.'/copy/conf/production/config-itop.php');
		$this->assertFileDoesNotExist($this->sDir.'/copy/conf/production/sensitive-config-itop.yml');
		$this->assertFileDoesNotExist($this->sDir.'/copy/conf/test/sensitive-config-itop.yml');
		$this->assertFalse(is_link($this->sDir.'/copy/conf/alias.txt') || file_exists($this->sDir.'/copy/conf/alias.txt'));
		// Source is left untouched
		$this->assertFileExists($this->sDir.'/src/conf/production/sensitive-config-itop.yml');
	}

	/** @since 3.2.5 N°10293 */
	public function testPrepareSensitiveParametersLocalFile(): void
	{
		$this->SetInstanceSensitiveConfigPath($this->sDir.'/src/conf');
		$sTmpFolder = $this->sDir.'/archive';
		$sArchived = $this->InvokeNonPublicMethod(DBBackup::class, 'PrepareSensitiveParametersLocalFile', $this->GetBackup(), [$sTmpFolder]);

		$this->assertSame($sTmpFolder.'/data/'.SensitiveParameters::LOCAL_FILE_NAME, $sArchived);
		$this->assertSame(file_get_contents(SensitiveParameters::GetDefaultLocalFilePath()), file_get_contents($sArchived));
	}
}
