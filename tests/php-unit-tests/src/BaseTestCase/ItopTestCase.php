<?php

/*
 * @copyright   Copyright (C) 2010-2024 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Test\UnitTest;

use CMDBSource;
use DeprecatedCallsLog;
use DOMDocument;
use MySQLTransactionNotClosedException;
use ParseError;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use ReflectionMethod;
use SetupUtils;
use Symfony\Component\ErrorHandler\Error\FatalError;
use Symfony\Component\HttpKernel\KernelInterface;

use const DEBUG_BACKTRACE_IGNORE_ARGS;

/**
 * Class ItopTestCase
 *
 * Helper class to extend for tests that DO NOT need to access the DataModel or the Database,
 * but still need to access the iTop core classes and optionally boot the Symfony kernel (to access the services container).
 *
 * @since 3.0.4 3.1.1 3.2.0 N°6658 move some setUp/tearDown code to the corresponding methods *BeforeClass to speed up tests process time.
 */
abstract class ItopTestCase extends KernelTestCase
{
	public const TEST_LOG_DIR = 'test';
	protected array $aFileToClean = [];

	/**
	 * @var bool
	 * @since 3.0.4 3.1.1 3.2.0 N°6976 Allow to enable/disable {@see DeprecatedCallsLog} error handler
	 */
	public const DISABLE_DEPRECATEDCALLSLOG_ERRORHANDLER = true;
	public static $DEBUG_UNIT_TEST = false;
	protected static $aBackupStaticProperties = [];
	public ?array $aLastCurlGetInfo = null;
	/**
	 * @link https://docs.phpunit.de/en/9.6/annotations.html#preserveglobalstate PHPUnit `preserveGlobalState` annotation documentation
	 *
	 * @since 3.0.4 3.1.1 3.2.0 N°6658 Override default value creation so that we don't need to add the annotation on each test classes that have runInSeparateProcess.
	 *                    This parameter isn't used when test is run in the same process so ok to change it globally !
	 */
	protected $preserveGlobalState = false;

	/**
	 * This method is called before the first test of this test class is run (in the current process).
	 */
	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();

		static::$DEBUG_UNIT_TEST = getenv('DEBUG_UNIT_TEST');

		require_once __DIR__.'/../../../../approot.inc.php';

		if ((static::DISABLE_DEPRECATEDCALLSLOG_ERRORHANDLER)
			&& (false === defined(ITOP_PHPUNIT_RUNNING_CONSTANT_NAME))) {
			// setUp might be called multiple times, so protecting the define() call !
			define(ITOP_PHPUNIT_RUNNING_CONSTANT_NAME, true);
		}

		// This is mostly for interactive usage, to warn the developer that the tests will be slow and point her to the php.ini file
		static $bCheckedXDebug = false;
		if (!$bCheckedXDebug) {
			$bCheckedXDebug = true;
			if (extension_loaded('xdebug') && ini_get('xdebug.mode') != '') {
				echo "Xdebug is enabled (xdebug.mode='".ini_get('xdebug.mode')."'), this will slow down the tests.\n";
				$sIniFile = php_ini_loaded_file();
				if ($sIniFile) {
					echo "This can be tuned in $sIniFile\n";
				}
			}
		}

		// Required to boot the portal symfony Kernel
		$_ENV['PORTAL_ID'] = 'itop-portal';
	}

	/**
	 * This method is called after the last test of this test class is run (in the current process).
	 */
	public static function tearDownAfterClass(): void
	{
		parent::tearDownAfterClass();

		if (method_exists('utils', 'GetConfig')) {
			// Reset the config by forcing the load from disk
			$oConfig = \utils::GetConfig(true);
			if (method_exists('MetaModel', 'SetConfig')) {
				\MetaModel::SetConfig($oConfig);
			}
		}
		if (method_exists('Dict', 'SetUserLanguage')) {
			\Dict::SetUserLanguage();
		}
	}

	/**
	 * @param array $args
	 * @param string $sExportFileName relative to log folder
	 * @param array $aExcludedParams
	 * Function that aims to export the values of the parameters of a function in a file
	 * You can call the function anywhere like following :
	 * ```
	 * require __DIR__ . '/../../../tests/php-unit-tests/vendor/autoload.php'; // required to include phpunit autoload
	 * ItopTestCase::ExportFunctionParameterValues(func_get_args(), "parameters.txt");
	 * ```
	 * Useful to generate realistic data for tests providers
	 *
	 * @return string
	 * @throws \ReflectionException
	 */
	public static function ExportFunctionParameterValues(array $args, string $sExportFileName, array $aExcludedParams = []): string
	{
		// get sclass et function dans la callstrack

		// in the callstack get the call function name
		$aCallStack = debug_backtrace();
		$sCallFunction = $aCallStack[1]['function'];
		// in the casll stack get the call class name
		$sCallClass = $aCallStack[1]['class'];
		$reflectionFunc = new ReflectionMethod($sCallClass, $sCallFunction);
		$parameters = $reflectionFunc->getParameters();

		$aParamValues = [];
		foreach ($parameters as $index => $param) {
			$aParamValues[$param->getName()] = $args[$index] ?? null;
		}

		$paramValues = $aParamValues;
		foreach ($aExcludedParams as $sExcludedParam) {
			unset($paramValues[$sExcludedParam]);
		}

		// extract oPage from the array in parameters and make a foreach on exlucded parameters
		foreach ($aExcludedParams as $sExcludedParam) {
			unset($paramValues[$sExcludedParam]);
		}

		$var_export = var_export($paramValues, true);
		file_put_contents(APPROOT.'/log/'.$sExportFileName, $var_export);
		return $var_export;
	}

	protected function setUp(): void
	{
		parent::setUp();

		// Check globals
		global $fItopStarted;
		if (is_null($fItopStarted)) {
			$fItopStarted = microtime(true);
		}

		global $iItopInitialMemory;
		if (is_null($iItopInitialMemory)) {
			$iItopInitialMemory = memory_get_usage(true);
		}

		// Hack - Required the first time the Portal kernel is booted on a newly installed iTop
		$_ENV['COMBODO_PORTAL_BASE_ABSOLUTE_PATH'] = __DIR__.'/../../../../../env-production/itop-portal-base/portal/public/';

		$this->LoadRequiredItopFiles();
		$this->LoadRequiredTestFiles();
	}

	/**
	 * @throws \MySQLTransactionNotClosedException see N°5538
	 *
	 * @since 2.7.8 3.0.3 3.1.0 N°5538
	 * @since 3.0.4 3.1.1 3.2.0 N°6658 if transaction not closed, we are now doing a rollback
	 */
	protected function tearDown(): void
	{
		parent::tearDown();

		if (CMDBSource::IsInsideTransaction()) {
			// Nested transactions were opened but not finished !
			// Rollback to avoid side effects on next tests
			while (CMDBSource::IsInsideTransaction()) {
				CMDBSource::Query('ROLLBACK');
			}
			throw new MySQLTransactionNotClosedException('Some DB transactions were opened but not closed ! Fix the code by adding ROLLBACK or COMMIT statements !', []);
		}

		foreach ($this->aFileToClean as $sPath) {
			echo "aFileToClean: $sPath \n";
			if (is_file($sPath)) {
				@unlink($sPath);
				continue;
			}

			SetupUtils::tidydir($sPath);
			SetupUtils::rrmdir($sPath);
		}
	}

	/**
	 * Helper than can be called in the context of a data provider
	 *
	 * @since 3.0.4 3.1.1 3.2.0 N°6658 method creation
	 */
	public static function GetAppRoot()
	{
		if (defined('APPROOT')) {
			return APPROOT;
		}

		$sAppRootPath = static::GetFirstDirUpContainingFile(__DIR__, 'approot.inc.php');

		return $sAppRootPath.'/';
	}

	private static function GetFirstDirUpContainingFile(string $sSearchPath, string $sFileToFindGlobPattern): ?string
	{
		for ($iDepth = 0; $iDepth < 8; $iDepth++) {
			$aGlobFiles = glob($sSearchPath.'/'.$sFileToFindGlobPattern);
			if (is_array($aGlobFiles) && (count($aGlobFiles) > 0)) {
				return $sSearchPath.'/';
			}
			$iOffsetSep = strrpos($sSearchPath, '/');
			if ($iOffsetSep === false) {
				$iOffsetSep = strrpos($sSearchPath, '\\');
				if ($iOffsetSep === false) {
					// Do not throw an exception here as PHPUnit will not show it clearly when determing the list of test to perform
					return 'Could not find the approot file in '.$sSearchPath;
				}
			}
			$sSearchPath = substr($sSearchPath, 0, $iOffsetSep);
		}
		return null;
	}

	/**
	 * Overload this method to require necessary files through {@see \Combodo\iTop\Test\UnitTest\ItopTestCase::RequireOnceItopFile()}
	 *
	 * @return void
	 * @since 2.7.9 3.0.4 3.1.0
	 */
	protected function LoadRequiredItopFiles(): void
	{
		// At least make sure that the autoloader will be loaded, and that the APPROOT constant is defined
		require_once __DIR__.'/../../../../approot.inc.php';
	}

	/**
	 * Overload this method to require necessary files through {@see \Combodo\iTop\Test\UnitTest\ItopTestCase::RequireOnceUnitTestFile()}
	 *
	 * @return void
	 * @since 2.7.10 3.0.4 3.1.0
	 */
	protected function LoadRequiredTestFiles(): void
	{
		// Empty until we actually need to require some files in the class
	}

	/**
	 * Require once an iTop file (core or extension) from its relative path to the iTop root dir.
	 * This ensure to always use the right absolute path, especially in {@see \Combodo\iTop\Test\UnitTest\ItopTestCase::RequireOnceUnitTestFile()}
	 *
	 * @param string $sFileRelPath Rel. path (from iTop root dir) of the iTop file (core or extension) to require (eg. 'core/attributedef.class.inc.php' for <ITOP>/core/attributedef.class.inc.php)
	 *
	 * @return void
	 * @since 2.7.9 3.0.3 3.1.0 N°5608 Add method after PHPUnit directory moving
	 */
	protected function RequireOnceItopFile(string $sFileRelPath): void
	{
		require_once $this->GetAppRoot().$sFileRelPath;
	}

	/**
	 * Require once a unit test file (eg. a mock class) from its relative path from the *current* dir.
	 * This ensure that required files don't crash when unit tests dir is moved in the iTop structure (see N°5608)
	 *
	 * @param string $sFileRelPath Rel. path (from the *current* dir) of the unit test file to require (eg. './WeeklyScheduledProcessMockConfig.php' for <ITOP>/tests/php-unit-tests/unitary-tests/core/WeeklyScheduledProcessMockConfig.php in Combodo\iTop\Test\UnitTest\Core\WeeklyScheduledProcessTest)
	 *
	 * @return void
	 * @since 2.7.9 3.0.3 3.1.0 N°5608 Add method after PHPUnit directory moving
	 */
	protected function RequireOnceUnitTestFile(string $sFileRelPath): void
	{
		$aStack = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
		$sCallerDirAbsPath = dirname($aStack[0]['file']);

		require_once $sCallerDirAbsPath.DIRECTORY_SEPARATOR.$sFileRelPath;
	}

	protected function debug($sMsg)
	{
		if (static::$DEBUG_UNIT_TEST) {
			if (is_string($sMsg)) {
				echo "$sMsg\n";
			} else {
				/** @noinspection ForgottenDebugOutputInspection */
				print_r($sMsg);
			}
		}
	}

	public function GetMicroTime()
	{
		list($uSec, $sec) = explode(" ", microtime());
		return ((float)$uSec + (float)$sec);
	}

	public function WriteToCsvHeader($sFilename, $aHeader)
	{
		$sResultFile = APPROOT.'log/'.$sFilename;
		if (is_file($sResultFile)) {
			@unlink($sResultFile);
		}
		SetupUtils::builddir(dirname($sResultFile));
		file_put_contents($sResultFile, implode(';', $aHeader)."\n");
	}

	public function WriteToCsvData($sFilename, $aData)
	{
		$sResultFile = APPROOT.'log/'.$sFilename;
		$file = fopen($sResultFile, 'a');
		fputs($file, implode(';', $aData)."\n");
		fclose($file);
	}

	public function GetTestId()
	{
		$sId = str_replace('"', '', $this->getName());
		$sId = str_replace(' ', '_', $sId);

		return $sId;
	}

	/**
	 * @since 2.7.4 3.0.0
	 */
	public function InvokeNonPublicStaticMethod($sObjectClass, $sMethodName, $aArgs = [])
	{
		return $this->InvokeNonPublicMethod($sObjectClass, $sMethodName, null, $aArgs);
	}

	/**
	 * @param string $sObjectClass for example DBObject::class
	 * @param string $sMethodName
	 * @param ?object $oObject
	 * @param array $aArgs
	 *
	 * @return mixed method result
	 *
	 * @throws \ReflectionException
	 *
	 * @since 2.7.4 3.0.0
	 */
	public function InvokeNonPublicMethod($sObjectClass, $sMethodName, $oObject, $aArgs = [])
	{
		$class = new \ReflectionClass($sObjectClass);
		$method = $class->getMethod($sMethodName);
		$method->setAccessible(true);

		return $method->invokeArgs($oObject, $aArgs);
	}

	/**
	 * @since 2.7.10 3.1.0
	 */
	public function GetNonPublicStaticProperty(string $sClass, string $sProperty)
	{
		/** @noinspection OneTimeUseVariablesInspection */
		$oProperty = $this->GetProperty($sClass, $sProperty);

		return $oProperty->getValue();
	}

	/**
	 * @param object $oObject
	 * @param string $sProperty
	 *
	 * @return mixed property
	 *
	 * @since 2.7.8 3.0.3 3.1.0
	 */
	public function GetNonPublicProperty(object $oObject, string $sProperty)
	{
		/** @noinspection OneTimeUseVariablesInspection */
		$oProperty = $this->GetProperty(get_class($oObject), $sProperty);

		return $oProperty->getValue($oObject);
	}

	/**
	 * Backup every static property of the class (even protected ones)
	 * @param string $sClass
	 *
	 * @return void
	 *
	 * @since 3.2.0
	 */
	public static function BackupStaticProperties($sClass)
	{
		$class = new \ReflectionClass($sClass);
		foreach ($class->getProperties() as $property) {
			if (!$property->isStatic()) {
				continue;
			}
			$property->setAccessible(true);
			static::$aBackupStaticProperties[$sClass][$property->getName()] = $property->getValue();
		}
	}

	/**
	 * Restore every static property of the class (even protected ones)
	 * @param string $sClass
	 *
	 * @return void
	 *
	 * @since 3.2.0
	 */
	public static function RestoreStaticProperties($sClass)
	{
		$class = new \ReflectionClass($sClass);
		foreach ($class->getProperties() as $property) {
			if (!$property->isStatic()) {
				continue;
			}
			$property->setAccessible(true);
			$property->setValue(null, static::$aBackupStaticProperties[$sClass][$property->getName()]);
		}
	}

	/**
	 * @since 2.7.10 3.1.0
	 */
	private function GetProperty(string $sClass, string $sProperty): \ReflectionProperty
	{
		$oClass = new \ReflectionClass($sClass);
		$oProperty = $oClass->getProperty($sProperty);
		$oProperty->setAccessible(true);

		return $oProperty;
	}

	/**
	 * @param object $oObject
	 * @param string $sProperty
	 * @param $value
	 *
	 * @since 2.7.8 3.0.3 3.1.0
	 */
	public function SetNonPublicProperty($oObject, string $sProperty, $value)
	{
		$oProperty = $this->GetProperty(get_class($oObject), $sProperty);
		$oProperty->setValue($oObject, $value);
	}

	/**
	 * @since 2.7.10 3.1.0
	 */
	public function SetNonPublicStaticProperty(string $sClass, string $sProperty, $value)
	{
		$oProperty = $this->GetProperty($sClass, $sProperty);
		$oProperty->setValue(null, $value);
	}

	public static function RecurseRmdir($dir)
	{
		if (is_dir($dir)) {
			$objects = scandir($dir);
			foreach ($objects as $object) {
				if ($object != "." && $object != "..") {
					if (is_dir($dir.DIRECTORY_SEPARATOR.$object)) {
						static::RecurseRmdir($dir.DIRECTORY_SEPARATOR.$object);
					} else {
						unlink($dir.DIRECTORY_SEPARATOR.$object);
					}
				}
			}
			rmdir($dir);
		}
	}

	public static function CreateTmpdir()
	{
		$sTmpDir = tempnam(sys_get_temp_dir(), '');
		if (file_exists($sTmpDir)) {
			unlink($sTmpDir);
		}
		mkdir($sTmpDir);
		if (is_dir($sTmpDir)) {
			return $sTmpDir;
		}

		return sys_get_temp_dir();
	}

	public static function RecurseMkdir($sDir)
	{
		if (strpos($sDir, DIRECTORY_SEPARATOR) === 0) {
			$sPath = DIRECTORY_SEPARATOR;
		} else {
			$sPath = "";
		}

		foreach (explode(DIRECTORY_SEPARATOR, $sDir) as $sSubDir) {
			if (($sSubDir === '..')) {
				break;
			}

			if ((trim($sSubDir) === '') || ($sSubDir === '.')) {
				continue;
			}

			$sPath .= $sSubDir.DIRECTORY_SEPARATOR;
			if (!is_dir($sPath)) {
				var_dump($sPath);
				@mkdir($sPath);
			}
		}

	}

	public static function RecurseCopy($src, $dst)
	{
		$dir = opendir($src);
		@mkdir($dst);
		while (false !== ($file = readdir($dir))) {
			if (($file != '.') && ($file != '..')) {
				if (is_dir($src.'/'.$file)) {
					static::RecurseCopy($src.DIRECTORY_SEPARATOR.$file, $dst.DIRECTORY_SEPARATOR.$file);
				} else {
					copy($src.DIRECTORY_SEPARATOR.$file, $dst.DIRECTORY_SEPARATOR.$file);
				}
			}
		}
		closedir($dir);
	}

	/**
	 * An alternative to assertEquals in case the order of the elements in the array is not important
	 *
	 * @since 3.2.0
	 */
	protected function AssertArraysHaveSameItems(array $aExpected, array $aActual, string $sMessage = ''): void
	{
		sort($aActual);
		sort($aExpected);

		$sExpected = var_export($aExpected, true);
		$sActual = var_export($aActual, true);
		if ($sExpected === $sActual) {
			$this->assertTrue(true);
			return;
		}
		$sMessage .= "\nExpected:\n$sExpected\nActual:\n$sActual";

		$this->fail($sMessage);
	}

	/**
	 * The order of the files is not important
	 *
	 * @since 3.2.1
	 */
	public function AssertDirectoryListingEquals(array $aExpected, string $sDir, string $sMessage = ''): void
	{
		$aFiles = [];

		foreach (scandir($sDir) as $sFile) {
			if ($sFile !== '.' && $sFile !== '..') {
				$aFiles[] = basename($sFile);
			}
		}

		$this->AssertArraysHaveSameItems($aExpected, $aFiles, $sMessage);
	}

	/**
	 * @since 3.2.1
	 */
	protected static function AssertDateEqualsNow($sActualDate, $sMessage = ''): void
	{
		$oActualDate = \DateTime::createFromFormat(\AttributeDate::GetInternalFormat(), $sActualDate);
		$oNow = new \DateTime();
		$iTimeInterval = $oNow->diff($oActualDate)->s;
		self::assertLessThan(2, $iTimeInterval, $sMessage);
	}
	/**
	 * @since 3.2.1
	 */
	protected static function AssertDateTimeEqualsNow($sActualDate, $sMessage = ''): void
	{
		$oActualDateTime = \DateTime::createFromFormat(\AttributeDateTime::GetInternalFormat(), $sActualDate);
		$oNow = new \DateTime();
		$iTimeInterval = $oNow->diff($oActualDateTime)->s;
		self::assertLessThan(2, $iTimeInterval, $sMessage);
	}

	/**
	 * @since 3.3.0
	 */
	protected static function AssertPHPCodeIsValid(string $sPHPCode, $sMessage = ''): void
	{
		try {
			eval($sPHPCode);
		} catch (ParseError $e) {
			$aLines = explode("\n", $sPHPCode);
			foreach ($aLines as $iLine => $sLine) {
				echo sprintf("%02d: %s\n", $iLine + 1, $sLine);
			}
			echo 'Parse Error: '.$e->getMessage().' at line: '.$e->getLine()."\n";
			self::fail($sMessage);
		}
	}

	/**
	 * Control which Kernel will be loaded when invoking the bootKernel method
	 *
	 * @see static::bootKernel(), static::getContainer()
	 * @see  \Combodo\iTop\Kernel, \Combodo\iTop\Portal\Kernel
	 *
	 * @param string $sKernelClass
	 *
	 * @since 3.2.1
	 */
	protected static function SetKernelClass(string $sKernelClass): void
	{
		$_SERVER['KERNEL_CLASS'] = $sKernelClass;
	}

	protected static function bootKernel(array $options = []): KernelInterface
	{
		if (!array_key_exists('KERNEL_CLASS', $_SERVER)) {
			throw new \LogicException('static::SetKernelClass() must be called before booting the kernel.');
		}
		return parent::bootKernel($options);
	}

	/**
	 * @author Ain Tohvri <https://mstdn.social/@tekkie>
	 *
	 * @since 3.2.1
	 */
	protected static function ReadTail($sFilename, $iLines = 1)
	{
		$handle = fopen($sFilename, "r");
		$iLineCounter = $iLines;
		$iPos = -2;
		$bBeginning = false;
		$aLines = [];
		while ($iLineCounter > 0) {
			$sChar = " ";
			while ($sChar != "\n") {
				if (fseek($handle, $iPos, SEEK_END) == -1) {
					$bBeginning = true;
					break;
				}
				$sChar = fgetc($handle);
				$iPos--;
			}
			$iLineCounter--;
			if ($bBeginning) {
				rewind($handle);
			}
			$aLines[$iLines - $iLineCounter - 1] = fgets($handle);
			if ($bBeginning) {
				break;
			}
		}
		fclose($handle);
		return array_reverse($aLines);
	}

	/**
	* @param $sUrl
	* @param array|null $aPostFields
	* @param array|null $aCurlOptions
	* @param $bXDebugEnabled
	* @return string
	 */
	protected function CallUrl($sUrl, ?array $aPostFields = [], ?array $aCurlOptions = [], $bXDebugEnabled = false): string
	{
		$ch = curl_init();
		if ($bXDebugEnabled) {
			curl_setopt($ch, CURLOPT_COOKIE, "XDEBUG_SESSION=phpstorm");
		}

		curl_setopt($ch, CURLOPT_URL, $sUrl);
		curl_setopt($ch, CURLOPT_POST, $aCurlOptions[CURLOPT_POST] ?? 1);// set post data to true
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		// Force disable of certificate check as most of dev / test env have a self-signed certificate
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
		curl_setopt_array($ch, $aCurlOptions);
		if ($this->IsArrayOfArray($aPostFields)) {
			curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($aPostFields));
		} else {
			curl_setopt($ch, CURLOPT_POSTFIELDS, $aPostFields);
		}

		$sOutput = curl_exec($ch);

		$info = curl_getinfo($ch);
		$this->aLastCurlGetInfo = $info;
		$sErrorMsg = curl_error($ch);
		$iErrorCode = curl_errno($ch);
		if (PHP_VERSION_ID < 80000) {
			curl_close($ch);
		}

		\IssueLog::Info(__METHOD__, null, ['url' => $sUrl, 'error' => $sErrorMsg, 'error_code' => $iErrorCode, 'post_fields' => $aPostFields, 'info' => $info]);

		return $sOutput;
	}

	private function IsArrayOfArray(array $aStruct): bool
	{
		foreach ($aStruct as $k => $v) {
			if (is_array($v)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @since 3.2.4 N°10361 Normalize the separator before the requested URI.
	 */
	protected function CallItopUri(string $sUri, ?array $aPostFields = [], ?array $aCurlOptions = [], $bXDebugEnabled = false): string
	{
		$sUrl = rtrim(\MetaModel::GetConfig()->Get('app_root_url'), '/').'/'.ltrim($sUri, '/');

		// Add PHP version in header to be able to handle Docker dev environments with automatic PHP version detection (instead of hardcoding the PHP version in the app_root_url)
		$sPhpVersion = PHP_VERSION;
		$aPhpVersionParts = explode('.', $sPhpVersion);
		$sPhpVersionHeaderValue = ($aPhpVersionParts[0] ?? '0').($aPhpVersionParts[1] ?? '0');
		$aCurlOptions = $aCurlOptions ?? [];
		$aCurlOptions[CURLOPT_HTTPHEADER] = array_merge(
			$aCurlOptions[CURLOPT_HTTPHEADER] ?? [],
			['X-PHP-Version: '.$sPhpVersionHeaderValue]
		);

		return $this->CallUrl($sUrl, $aPostFields, $aCurlOptions, $bXDebugEnabled);
	}

	/**
	 * Return a temporary file path. that will be cleaned up by tearDown()
	 *
	 * @return string: temporary file path: file prefix include phpunit test method name
	 */
	public function GetTemporaryFilePath(): string
	{
		$sPrefix = $this->getName(false);
		$sPath = tempnam(sys_get_temp_dir(), $sPrefix);
		$this->aFileToClean[] = $sPath;
		return $sPath;
	}

	/**
	 * @param $sXML
	 *
	 * @return false|string
	 */
	protected function CanonicalizeXML($sXML)
	{
		// Canonicalize the expected XML (to cope with indentation)
		$oExpectedDocument = new DOMDocument();
		$oExpectedDocument->preserveWhiteSpace = false;
		$oExpectedDocument->formatOutput = true;
		$oExpectedDocument->loadXML($sXML);

		$sSavedXML = $oExpectedDocument->SaveXML();

		return str_replace(' encoding="UTF-8"', '', $sSavedXML);
	}

	/**
	 * @param $sExpected
	 * @param $sActual
	 * @param string $sMessage
	 */
	protected function AssertEqualiTopXML($sExpected, $sActual, string $sMessage = '')
	{
		// Note: assertEquals reports the differences in a diff which is easier to interpret (in PHPStorm)
		// as compared to the report given by assertEqualXMLStructure
		static::assertEquals($this->CanonicalizeXML($sExpected), $this->CanonicalizeXML($sActual), $sMessage);
	}
}
