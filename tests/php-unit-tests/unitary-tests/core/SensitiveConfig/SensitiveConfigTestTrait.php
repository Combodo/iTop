<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Core\SensitiveConfig;

use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;
use Combodo\iTop\Core\Config\Sensitive\SensitiveParameters;
use ConfigPlaceholdersResolver;
use SetupUtils;

/**
 * Fixtures for N°10293 tests: everything lives in a temporary directory
 */
trait SensitiveConfigTestTrait
{
	protected string $sFixtureDir;

	/** @return array<string, string> database parameters, all sensitive and without usable default */
	protected function GetDBSettings(): array
	{
		return ['db_host' => 'localhost', 'db_user' => 'itop', 'db_name' => 'itop', 'db_subname' => ''];
	}

	protected function GetDBYaml(): string
	{
		return "db_host: localhost\ndb_user: itop\ndb_name: itop\ndb_subname: ''\n";
	}

	protected function CreateFixtureDir(): void
	{
		$this->sFixtureDir = sys_get_temp_dir().'/itop-sensitive-'.bin2hex(random_bytes(6));
		mkdir($this->sFixtureDir, 0700, true);
	}

	protected function RemoveFixtureDir(): void
	{
		if (isset($this->sFixtureDir) && is_dir($this->sFixtureDir)) {
			$this->RemoveDir($this->sFixtureDir);
		}
	}

	private function RemoveDir(string $sDir): void
	{
		foreach (scandir($sDir) as $sEntry) {
			if ($sEntry === '.' || $sEntry === '..') {
				continue;
			}
			$sPath = $sDir.'/'.$sEntry;
			is_dir($sPath) && !is_link($sPath) ? $this->RemoveDir($sPath) : unlink($sPath);
		}
		rmdir($sDir);
	}

	protected function WriteFile(string $sName, string $sContent): string
	{
		$sPath = $this->sFixtureDir.'/'.$sName;
		@mkdir(dirname($sPath), 0700, true);
		file_put_contents($sPath, $sContent);

		return $sPath;
	}

	/**
	 * @param array $aSettings $MySettings
	 * @param array $aModuleSettings $MyModuleSettings
	 */
	protected function WriteConfigFile(array $aSettings, array $aModuleSettings = [], string $sName = 'config-itop.php'): string
	{
		$sContent = "<?php\n\$MySettings = ".var_export($aSettings, true).";\n"
			."\$MyModuleSettings = ".var_export($aModuleSettings, true).";\n"
			."\$MyModules = array('addons' => array('user rights' => 'addons/userrights/userrightsprofile.class.inc.php'));\n?>";

		return $this->WriteFile($sName, $sContent);
	}

	protected function CreateStore(?string $sYaml, string $sLocal = null, ?array $aEnv = null): SensitiveConfigStore
	{
		$sStorePath = $this->sFixtureDir.'/'.SensitiveConfigStore::FILE_NAME;
		if ($sYaml !== null) {
			file_put_contents($sStorePath, $sYaml);
		}
		$sLocalPath = $this->sFixtureDir.'/sensitive.parameters.env.local';
		if ($sLocal !== null) {
			file_put_contents($sLocalPath, $sLocal);
		}
		// Settings declared by the modules, as recorded by the setup next to the .local file
		$sMaterializedPath = $this->sFixtureDir.'/'.SensitiveParameters::MATERIALIZED_FILE_NAME;
		if (!is_file($sMaterializedPath)) {
			file_put_contents($sMaterializedPath, "authent-ldap.default_pwd\ncombodo-saml.privatekey\ncombodo-saml.x509cert\n");
		}
		$oResolver = ($aEnv === null) ? new ConfigPlaceholdersResolver(['NONE' => 1], ['NONE' => 1]) : new ConfigPlaceholdersResolver($aEnv, ['NONE' => 1]);

		return new SensitiveConfigStore($sStorePath, $oResolver, $sLocalPath);
	}
}
