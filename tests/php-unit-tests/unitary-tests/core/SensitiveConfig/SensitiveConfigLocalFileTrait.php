<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest\Core\SensitiveConfig;

use Combodo\iTop\Core\Config\Sensitive\SensitiveParameters;

/**
 * N°10293: the root directory of the sensitive store is only read from the instance-wide .local file.
 * Tests running the real code paths (setup, CLI) temporarily set it there; the .local file and
 * the generated file (rewritten by the setup) are restored afterwards.
 *
 * @since 3.2.4 N°10293
 */
trait SensitiveConfigLocalFileTrait
{
	/** @var array<string, string|false> original content of the instance-wide files, false when absent */
	private array $aOriginalInstanceSensitiveFiles = [];

	/** @since 3.2.4 N°10293 */
	protected function SetInstanceSensitiveConfigPath(string $sRoot): void
	{
		$sFile = SensitiveParameters::GetDefaultLocalFilePath();
		if ($this->aOriginalInstanceSensitiveFiles === []) {
			foreach ([$sFile, SensitiveParameters::GetDefaultMaterializedFilePath()] as $sPath) {
				$this->aOriginalInstanceSensitiveFiles[$sPath] = is_file($sPath) ? file_get_contents($sPath) : false;
			}
		}
		$sKept = rtrim(preg_replace('/^\s*'.SensitiveParameters::CONFIG_PATH_KEY.'\s*=.*$/m', '', (string)$this->aOriginalInstanceSensitiveFiles[$sFile]));
		file_put_contents($sFile, ($sKept === '' ? '' : $sKept."\n").SensitiveParameters::CONFIG_PATH_KEY.'='.$sRoot."\n");
	}

	/** @since 3.2.4 N°10293 */
	protected function RestoreInstanceLocalFile(): void
	{
		foreach ($this->aOriginalInstanceSensitiveFiles as $sPath => $sContent) {
			if ($sContent === false) {
				@unlink($sPath);
			} else {
				file_put_contents($sPath, $sContent);
			}
		}
		$this->aOriginalInstanceSensitiveFiles = [];
	}
}
