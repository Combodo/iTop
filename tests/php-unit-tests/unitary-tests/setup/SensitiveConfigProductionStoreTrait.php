<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Setup;

use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;
use Combodo\iTop\Test\UnitTest\Core\SensitiveConfig\SensitiveConfigLocalFileTrait;
use Dict;
use ReflectionProperty;

require_once dirname(__DIR__).'/core/SensitiveConfig/SensitiveConfigLocalFileTrait.php';

/**
 * N°10293: temporary sensitive store of the production environment of this instance, outside of the iTop directories.
 * The .local file and the dictionaries loaded by the setup are restored afterwards.
 *
 * @since 3.2.4 N°10293
 */
trait SensitiveConfigProductionStoreTrait
{
	use SensitiveConfigLocalFileTrait;

	/** @since 3.2.4 N°10293 */
	private string $sSensitiveRoot = '';
	/** @var array<string, mixed> @since 3.2.4 N°10293 */
	private array $aSensitiveDictState = [];

	/** @since 3.2.4 N°10293 */
	protected function SetUpSensitiveProductionRoot(): void
	{
		foreach (['m_aData', 'm_aLanguages', 'm_sDefaultLanguage', 'm_sCurrentLanguage'] as $sProperty) {
			$oProperty = new ReflectionProperty(Dict::class, $sProperty);
			$oProperty->setAccessible(true);
			$this->aSensitiveDictState[$sProperty] = $oProperty->getValue();
		}
		$this->sSensitiveRoot = sys_get_temp_dir().'/itop-setup-db-'.bin2hex(random_bytes(6));
		mkdir($this->sSensitiveRoot.'/production', 0700, true);
		$this->SetInstanceSensitiveConfigPath($this->sSensitiveRoot);
	}

	/** @since 3.2.4 N°10293 */
	protected function TearDownSensitiveProductionRoot(): void
	{
		$this->RestoreInstanceLocalFile();
		foreach ($this->aSensitiveDictState as $sProperty => $value) {
			$oProperty = new ReflectionProperty(Dict::class, $sProperty);
			$oProperty->setAccessible(true);
			$oProperty->setValue(null, $value);
		}
		$sStore = $this->GetSensitiveProductionStorePath();
		if (is_file($sStore)) {
			unlink($sStore);
		}
		rmdir($this->sSensitiveRoot.'/production');
		rmdir($this->sSensitiveRoot);
	}

	/** @since 3.2.4 N°10293 */
	protected function GetSensitiveProductionStorePath(): string
	{
		return $this->sSensitiveRoot.'/production/'.SensitiveConfigStore::FILE_NAME;
	}

	/**
	 * Activate the mode with witness values, never the real ones
	 *
	 * @since 3.2.4 N°10293
	 */
	protected function ActivateSensitiveProductionStore(): void
	{
		file_put_contents($this->GetSensitiveProductionStorePath(), "db_pwd: 'WITNESS_DB_PWD'\nencryption_key: 'WITNESS_KEY'\n");
	}
}
