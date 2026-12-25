<?php

namespace Combodo\iTop\Test\UnitTest\Module\iTopPortalBase;

use Combodo\iTop\Portal\Attribute\PortalObjectFactory;
use Combodo\iTop\Portal\Controller\ObjectController;
use Combodo\iTop\Portal\Helper\LifecycleValidatorHelper;
use Combodo\iTop\Portal\Helper\ScopeValidatorHelper;
use Combodo\iTop\Portal\Helper\SecurityHelper;
use Combodo\iTop\Service\Module\ModuleService;
use Combodo\iTop\Test\UnitTest\ItopTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * @covers \Combodo\iTop\Portal\Helper\SecurityHelper::IsFactoryMethodAllowed
 * @since 3.2.5 3.3.2 N°9505
 */
class SecurityHelperTest extends ItopTestCase
{
	protected function LoadRequiredItopFiles(): void
	{
		parent::LoadRequiredItopFiles();
		$this->RequireOnceItopFile('core/userrights.class.inc.php');
		$this->RequireOnceItopFile('env-production/itop-portal-base/portal/vendor/autoload.php');
	}

	#[PortalObjectFactory]
	public static function StampedFactory(): void
	{
	}

	public static function UnstampedFactory(): void
	{
	}

	#[PortalObjectFactory]
	private static function PrivateStampedFactory(): void
	{
	}

	#[PortalObjectFactory]
	public function InstanceStampedFactory(): void
	{
	}

	public static function GetFactoryMethods(): array
	{
		return [
			'stamped method' => [self::class.'::StampedFactory', true],
			'stamped method qualified class name' => ['\\'.self::class.'::StampedFactory', true],
			'stamped method case insensitive name' => [strtolower(self::class.'::StampedFactory'), true],
			'unstamped method' => [self::class.'::UnstampedFactory', false],
			'stamped non public method' => [self::class.'::PrivateStampedFactory', false],
			'stamped instance method' => [self::class.'::InstanceStampedFactory', false],
			'core method' => ['MetaModel::IsValidClass', false],
			'application method' => ['utils::GetConfig', false],
			'service method' => [ModuleService::class.'::GetInstance', false],
			'module method' => [ObjectController::class.'::RegisterTemplates', false],
			'global function' => ['strlen', false],
			'application function' => ['EndsWith', false],
			'internal method' => ['Closure::fromCallable', false],
			'library method' => [Request::class.'::create', false],
			'module library method' => ['ComposerAutoloaderInitCombodo_ItopPortalBase_Portal::getLoader', false],
			'inherited library method' => [self::class.'::assertTrue', false],
			'instance method' => [ModuleService::class.'::GetCompiledModuleVersion', false],
			'private method' => [ModuleService::class.'::GetModuleNameFromPath', false],
			'unknown method' => [ModuleService::class.'::UnknownFactoryMethod', false],
			'unknown class' => ['UnknownPortalObjectFactoryClass::Create', false],
			'extra separator' => ['MetaModel::IsValidClass::Create', false],
			'empty name' => ['', false],
		];
	}

	/**
	 * @dataProvider GetFactoryMethods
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
