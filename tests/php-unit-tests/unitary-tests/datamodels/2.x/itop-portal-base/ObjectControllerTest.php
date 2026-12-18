<?php

namespace Combodo\iTop\Test\UnitTest\Module\iTopPortalBase;

use Combodo\iTop\Portal\Attribute\PortalObjectFactory;
use Combodo\iTop\Portal\Brick\BrickCollection;
use Combodo\iTop\Portal\Controller\ObjectController;
use Combodo\iTop\Portal\Helper\ContextManipulatorHelper;
use Combodo\iTop\Portal\Helper\NavigationRuleHelper;
use Combodo\iTop\Portal\Helper\ObjectFormHandlerHelper;
use Combodo\iTop\Portal\Helper\RequestManipulatorHelper;
use Combodo\iTop\Portal\Helper\ScopeValidatorHelper;
use Combodo\iTop\Portal\Helper\SecurityHelper;
use Combodo\iTop\Portal\Routing\UrlGenerator;
use Combodo\iTop\Test\UnitTest\ItopTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * @covers \Combodo\iTop\Portal\Controller\ObjectController::CreateFromFactoryAction
 * @since 3.2.5 3.3.2 N°9505
 */
class ObjectControllerTest extends ItopTestCase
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

	public static function GetInvalidFactoryNames(): array
	{
		return [
			'invalid encoding' => ['%%%'],
			'invalid encoding of existing method' => [base64_encode('MetaModel::IsValidClass').'!'],
			'global function' => [base64_encode('strlen')],
			'unstamped method' => [base64_encode('MetaModel::IsValidClass')],
			'unknown method' => [base64_encode('MetaModel::UnknownFactoryMethod')],
		];
	}

	/**
	 * @dataProvider GetInvalidFactoryNames
	 */
	public function testCreateFromFactoryActionRejectsInvalidMethod(string $sEncodedMethodName): void
	{
		$oHelper = $this->getMockBuilder(SecurityHelper::class)
			->disableOriginalConstructor()
			->onlyMethods(['IsActionAllowed'])
			->getMock();
		$oHelper->expects($this->never())->method('IsActionAllowed');
		$oController = $this->CreateController($oHelper);

		try {
			$oController->CreateFromFactoryAction(new Request(), 'Person', '1', $sEncodedMethodName);
			$this->fail('An invalid method must not be used by a factory.');
		} catch (HttpException $oException) {
			$this->assertSame(Response::HTTP_BAD_REQUEST, $oException->getStatusCode());
		}
	}

	public function testCreateFromFactoryActionRequiresReadableOrigin(): void
	{
		$oHelper = $this->getMockBuilder(SecurityHelper::class)
			->disableOriginalConstructor()
			->onlyMethods(['IsActionAllowed'])
			->getMock();
		$oHelper->expects($this->once())
			->method('IsActionAllowed')
			->with(UR_ACTION_READ, 'Person', '1')
			->willReturn(false);
		$oController = $this->CreateController($oHelper);

		try {
			$oController->CreateFromFactoryAction(new Request(), 'Person', '1', base64_encode(self::class.'::StampedFactory'));
			$this->fail('An unreadable origin must not be used by a factory.');
		} catch (HttpException $oException) {
			$this->assertSame(Response::HTTP_NOT_FOUND, $oException->getStatusCode());
		}
	}

	private function CreateController(SecurityHelper $oHelper): ObjectController
	{
		$oScopeHelper = $this->createMock(ScopeValidatorHelper::class);
		$oScopeHelper->expects($this->never())->method('IsAllDataAllowedForScope');

		return new ObjectController(
			$oHelper,
			$oScopeHelper,
			$this->createMock(RequestManipulatorHelper::class),
			$this->createMock(UrlGenerator::class),
			$this->createMock(BrickCollection::class),
			$this->createMock(ObjectFormHandlerHelper::class),
			$this->createMock(NavigationRuleHelper::class),
			$this->createMock(ContextManipulatorHelper::class)
		);
	}
}
