<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Core\SensitiveConfig;

use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;
use Combodo\iTop\Test\UnitTest\ItopTestCase;
use ConfigException;

require_once __DIR__.'/SensitiveConfigTestTrait.php';

class SensitiveConfigStoreTest extends ItopTestCase
{
	use SensitiveConfigTestTrait;

	protected function setUp(): void
	{
		parent::setUp();
		$this->RequireOnceItopFile('core/config.class.inc.php');
		$this->CreateFixtureDir();
	}

	protected function tearDown(): void
	{
		$this->RemoveFixtureDir();
		parent::tearDown();
	}

	public function testDefaultPath(): void
	{
		$this->assertSame(APPCONF.'production/'.SensitiveConfigStore::FILE_NAME, SensitiveConfigStore::ForEnvironment('production')->GetPath());
	}

	/** @since 3.2.4 N°10293 */
	public function testPathFromLocalFile(): void
	{
		$sLocalFile = $this->WriteFile('paths.local', "+my.custom\nITOP_SENSITIVE_CONFIG_PATH=/tmp/x/\n");
		$oStore = SensitiveConfigStore::ForEnvironment('production', $sLocalFile);
		$this->assertSame('/tmp/x/production/'.SensitiveConfigStore::FILE_NAME, $oStore->GetPath());
		$this->assertSame($sLocalFile, $oStore->GetLocalFilePath());
	}

	/** @since 3.2.4 N°10293 */
	public function testDefaultPathWhenNotSetInLocalFile(): void
	{
		$sLocalFile = $this->WriteFile('paths.local', "+my.custom\n");
		$this->assertSame(APPCONF.'test/'.SensitiveConfigStore::FILE_NAME, SensitiveConfigStore::ForEnvironment('test', $sLocalFile)->GetPath());
		$this->assertSame(APPCONF.'test/'.SensitiveConfigStore::FILE_NAME, SensitiveConfigStore::ForEnvironment('test', $this->sFixtureDir.'/missing.local')->GetPath());
	}

	/** @since 3.2.4 N°10293 */
	public function testEnvironmentVariablesAreIgnored(): void
	{
		$sLocalFile = $this->WriteFile('paths.local', '');
		putenv('ITOP_SENSITIVE_CONFIG_PATH=/tmp/x/');
		$_SERVER['ITOP_SENSITIVE_CONFIG_PATH'] = '/etc/itop';
		try {
			$this->assertSame(APPCONF.'test/'.SensitiveConfigStore::FILE_NAME, SensitiveConfigStore::ForEnvironment('test', $sLocalFile)->GetPath());
		} finally {
			putenv('ITOP_SENSITIVE_CONFIG_PATH');
			unset($_SERVER['ITOP_SENSITIVE_CONFIG_PATH']);
		}
	}

	/** @since 3.2.4 N°10293 */
	public function testRelativePathIsRefused(): void
	{
		$sLocalFile = $this->WriteFile('paths.local', "ITOP_SENSITIVE_CONFIG_PATH=etc/itop\n");
		$this->expectException(ConfigException::class);
		$this->expectExceptionMessage('sensitive.parameters.env.local');
		SensitiveConfigStore::ForEnvironment('production', $sLocalFile);
	}

	public function testInvalidEnvironmentNameIsRefused(): void
	{
		$this->expectException(ConfigException::class);
		SensitiveConfigStore::ForEnvironment('../production');
	}

	public function testEnvironmentFromConfigFile(): void
	{
		$this->assertSame('production', SensitiveConfigStore::GetEnvironmentFromConfigFile(APPCONF.'production/config-itop.php'));
		$sBuildDir = APPCONF.'sensitivetest-build';
		$bCreated = !is_dir($sBuildDir) && mkdir($sBuildDir);
		try {
			$this->assertSame('sensitivetest', SensitiveConfigStore::GetEnvironmentFromConfigFile($sBuildDir.'/config-itop.php'));
		} finally {
			if ($bCreated) {
				rmdir($sBuildDir);
			}
		}
		$this->assertNull(SensitiveConfigStore::GetEnvironmentFromConfigFile($this->sFixtureDir.'/config-itop.php'));
		$this->assertNull(SensitiveConfigStore::GetEnvironmentFromConfigFile(null));
	}

	public function testInactiveWhenAbsent(): void
	{
		$oStore = $this->CreateStore(null);
		$this->assertFalse($oStore->IsActive());
		$this->assertSame([], $oStore->GetValues());
	}

	public function testValuesAreRead(): void
	{
		$oStore = $this->CreateStore("db_pwd: 'S3cr3t!'\nauthent-ldap.default_pwd: ldap\nlist_key: [a, b]\n");
		$this->assertTrue($oStore->IsActive());
		$this->assertSame('S3cr3t!', $oStore->Get('db_pwd'));
		$this->assertSame(['a', 'b'], $oStore->Get('list_key'));
		$this->assertTrue($oStore->Has('authent-ldap.default_pwd'));
		$this->assertFalse($oStore->Has('encryption_key'));
	}

	public function testEmptyFileIsAnEmptyMapping(): void
	{
		$oStore = $this->CreateStore('');
		$this->assertTrue($oStore->IsActive());
		$this->assertSame([], $oStore->GetValues());
	}

	public function testInvalidYamlNeverLeaksContent(): void
	{
		$oStore = $this->CreateStore("db_user: admin\ndb_pwd: 'WITNESS_SECRET_42\n  : : [\n");
		try {
			$oStore->GetValues();
			$this->fail('ConfigException expected');
		} catch (ConfigException $e) {
			$this->assertStringNotContainsString('WITNESS_SECRET_42', $e->getMessage());
			$this->assertStringNotContainsString('WITNESS_SECRET_42', (string)$e);
			$this->assertStringContainsString(SensitiveConfigStore::FILE_NAME, $e->getMessage());
			$this->assertStringContainsString('line', $e->getMessage());
		}
	}

	public function testListRootIsRefused(): void
	{
		$this->expectException(ConfigException::class);
		$this->CreateStore("- a\n- b\n")->GetValues();
	}

	public function testPhpObjectsAreNotInstantiated(): void
	{
		$this->expectException(\Throwable::class);
		$this->CreateStore("db_pwd: !php/object 'O:8:\"stdClass\":0:{}'\n")->GetValues();
	}

	public function testPlaceholderResolvedWhenFlagSet(): void
	{
		$oStore = $this->CreateStore("db_pwd: '%env(ITOP_DB_PASSWORD)%'\n", null, ['ITOP_CONFIG_PLACEHOLDERS' => 1, 'ITOP_DB_PASSWORD' => 'abc']);
		$this->assertSame('abc', $oStore->Get('db_pwd'));
	}

	public function testPlaceholderKeptWhenFlagAbsent(): void
	{
		$oStore = $this->CreateStore("db_pwd: '%env(ITOP_DB_PASSWORD)%'\n", null, ['ITOP_DB_PASSWORD' => 'abc']);
		$this->assertSame('%env(ITOP_DB_PASSWORD)%', $oStore->Get('db_pwd'));
	}

	public function testUnresolvedPlaceholderThrowsWithoutValue(): void
	{
		$oStore = $this->CreateStore("db_pwd: '%env(ITOP_MISSING_VAR)%'\nother: 'WITNESS_SECRET_42'\n", null, ['ITOP_CONFIG_PLACEHOLDERS' => 1]);
		try {
			$oStore->GetValues();
			$this->fail('ConfigException expected');
		} catch (ConfigException $e) {
			$this->assertStringNotContainsString('WITNESS_SECRET_42', (string)$e);
			$this->assertStringContainsString('db_pwd', $e->getMessage());
		}
	}

	// Setup: creation of the store (N°10293)

	public function testInitializeCreatesReadOnlyStore(): void
	{
		$oStore = $this->CreateStore(null);
		$this->assertFalse($oStore->IsActive());

		$oStore->Initialize(['encryption_key' => 'k3y', 'db_pwd' => '%env(ITOP_DB_PWD)%', 'authent-ldap.default_pwd' => "multi\nline"]);

		$this->assertTrue($oStore->IsActive());
		$this->assertSame(['authent-ldap.default_pwd', 'db_pwd', 'encryption_key'], $oStore->GetKeys());
		$this->assertSame('%env(ITOP_DB_PWD)%', $oStore->Get('db_pwd'));
		$this->assertSame("multi\nline", $oStore->Get('authent-ldap.default_pwd'));
		$this->assertSame('k3y', $oStore->Get('encryption_key'));
		if (DIRECTORY_SEPARATOR === '/') {
			$this->assertSame(0440, fileperms($oStore->GetPath()) & 0777);
		}
		$this->assertSame(['.', '..', SensitiveConfigStore::FILE_NAME], scandir($this->sFixtureDir), 'No temporary file left behind');
	}

	public function testInitializeWithoutValuesCreatesEmptyStore(): void
	{
		$oStore = $this->CreateStore(null);
		$oStore->Initialize([]);
		$this->assertTrue($oStore->IsActive());
		$this->assertSame([], $oStore->GetKeys());
	}

	public function testInitializeNeverOverwrites(): void
	{
		$oStore = $this->CreateStore("db_pwd: original\n");
		try {
			$oStore->Initialize(['db_pwd' => 'other']);
			$this->fail('ConfigException expected');
		} catch (ConfigException $e) {
			$this->assertStringNotContainsString('other', $e->getMessage());
		}
		$this->assertSame("db_pwd: original\n", file_get_contents($oStore->GetPath()));
	}

	public function testInitializeCreatesMissingDirectory(): void
	{
		$oStore = new SensitiveConfigStore($this->sFixtureDir.'/root/production/'.SensitiveConfigStore::FILE_NAME);
		$oStore->Initialize(['db_pwd' => 'pwd']);
		$this->assertTrue($oStore->IsActive());
	}

	/** @since 3.2.4 N°10293 */
	public function testCanBeInitializedInWritableDirectory(): void
	{
		$this->assertTrue($this->CreateStore(null)->CanBeInitialized());
	}

	/** @since 3.2.4 N°10293 */
	public function testCanBeInitializedWhenParentDirectoriesMustBeCreated(): void
	{
		$oStore = new SensitiveConfigStore($this->sFixtureDir.'/root/production/'.SensitiveConfigStore::FILE_NAME);
		$this->assertTrue($oStore->CanBeInitialized());
		$this->assertSame(['.', '..'], scandir($this->sFixtureDir), 'The check never creates directories');
	}

	/** @since 3.2.4 N°10293 */
	public function testCannotBeInitializedWhenTheFileExists(): void
	{
		$this->assertFalse($this->CreateStore("db_pwd: pwd\n")->CanBeInitialized());
	}

	/** @since 3.2.4 N°10293 */
	public function testCannotBeInitializedInReadOnlyDirectory(): void
	{
		$sDir = $this->sFixtureDir.'/readonly';
		mkdir($sDir, 0500);
		try {
			// Permissions are not enforced for root nor on Windows: the result follows the actual writability
			$bExpected = is_writable($sDir);
			$this->assertSame($bExpected, (new SensitiveConfigStore($sDir.'/production/'.SensitiveConfigStore::FILE_NAME))->CanBeInitialized());
			$this->assertSame($bExpected, (new SensitiveConfigStore($sDir.'/'.SensitiveConfigStore::FILE_NAME))->CanBeInitialized());
		} finally {
			chmod($sDir, 0700);
			rmdir($sDir);
		}
	}
}
