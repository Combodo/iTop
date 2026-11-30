<?php

namespace Combodo\iTop\Test\UnitTest\Module\iTopPortalBase;

use Combodo\iTop\Portal\Controller\ObjectController;
use Combodo\iTop\Portal\Helper\LifecycleValidatorHelper;
use Combodo\iTop\Portal\Helper\ScopeValidatorHelper;
use Combodo\iTop\Portal\Helper\SecurityHelper;
use Combodo\iTop\Service\Module\ModuleService;
use Combodo\iTop\Test\UnitTest\ItopTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * @covers \Combodo\iTop\Portal\Helper\SecurityHelper::IsFactoryMethodAllowed
 * @since 3.2.4 3.3.1 N°9505
 */
class SecurityHelperTest extends ItopTestCase
{
	/**
	 * @since 3.2.4 3.3.1 N°9505
	 */
	protected function LoadRequiredItopFiles(): void
	{
		parent::LoadRequiredItopFiles();
		$this->RequireOnceItopFile('core/userrights.class.inc.php');
		$this->RequireOnceItopFile('datamodels/2.x/itop-portal-base/portal/vendor/autoload.php');
	}

	/**
	 * @since 3.2.4 3.3.1 N°9505
	 */
	public static function GetFactoryMethods(): array
	{
		return [
			'core method' => ['MetaModel::IsValidClass', true],
			'application method' => ['utils::GetConfig', true],
			'service method' => [ModuleService::class.'::GetInstance', true],
			'qualified class name' => ['\\'.ModuleService::class.'::GetInstance', true],
			'case insensitive name' => [strtolower(ModuleService::class.'::GetInstance'), true],
			'module method' => [ObjectController::class.'::RegisterTemplates', true],
			'global function' => ['strlen', false],
			'application function' => ['EndsWith', false],
			'internal method' => ['Closure::fromCallable', false],
			'library method' => [Request::class.'::create', false],
			'module library method' => ['ComposerAutoloaderInitCombodo_ItopPortalBase_Portal::getLoader', false],
			'inherited library method' => [self::class.'::assertTrue', false],
			'test method' => [self::class.'::GetFactoryMethods', false],
			'instance method' => [ModuleService::class.'::GetCompiledModuleVersion', false],
			'private method' => [ModuleService::class.'::GetModuleNameFromPath', false],
			'unknown method' => [ModuleService::class.'::UnknownFactoryMethod', false],
			'unknown class' => ['UnknownPortalFactoryClass::Create', false],
			'extra separator' => ['MetaModel::IsValidClass::Create', false],
			'empty name' => ['', false],
		];
	}

	/**
	 * @dataProvider GetFactoryMethods
	 * @since 3.2.4 3.3.1 N°9505
	 */
	public function testIsFactoryMethodAllowed(string $sMethodName, bool $bExpected): void
	{
		$oHelper = new SecurityHelper(
			$this->createMock(ScopeValidatorHelper::class),
			$this->createMock(LifecycleValidatorHelper::class),
			false
		);

		$this->assertSame($bExpected, $oHelper->IsFactoryMethodAllowed($sMethodName));
	}

	/**
	 * @since 3.2.4 3.3.1 N°9505
	 */
	public function testIsFactoryMethodAllowedForDynamicMethod(): void
	{
		$oFactory = new class () {
			public static function __callStatic($sMethodName, $aArguments)
			{
				return null;
			}
		};
		$sMethodName = get_class($oFactory).'::CreateFromOrigin';
		$oHelper = new SecurityHelper(
			$this->createMock(ScopeValidatorHelper::class),
			$this->createMock(LifecycleValidatorHelper::class),
			false
		);

		$this->assertTrue(is_callable($sMethodName));
		$this->assertFalse($oHelper->IsFactoryMethodAllowed($sMethodName));
	}

	/**
	 * @since 3.2.4 3.3.1 N°9505
	 */
	public function testIsFactoryMethodAllowedForInheritedInternalMethod(): void
	{
		$oFactory = new class () extends \DateTimeImmutable {
		};
		$sMethodName = get_class($oFactory).'::createFromFormat';
		$oHelper = new SecurityHelper(
			$this->createMock(ScopeValidatorHelper::class),
			$this->createMock(LifecycleValidatorHelper::class),
			false
		);

		$this->assertTrue(is_callable($sMethodName));
		$this->assertFalse($oHelper->IsFactoryMethodAllowed($sMethodName));
	}
}
