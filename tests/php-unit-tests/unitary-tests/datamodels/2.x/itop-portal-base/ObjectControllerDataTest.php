<?php

namespace Combodo\iTop\Test\UnitTest\Module\iTopPortalBase;

use Combodo\iTop\Portal\Attribute\PortalObjectFactory;
use Combodo\iTop\Portal\Brick\BrickCollection;
use Combodo\iTop\Portal\Controller\ObjectController;
use Combodo\iTop\Portal\Helper\ContextManipulatorHelper;
use Combodo\iTop\Portal\Helper\LifecycleValidatorHelper;
use Combodo\iTop\Portal\Helper\NavigationRuleHelper;
use Combodo\iTop\Portal\Helper\ObjectFormHandlerHelper;
use Combodo\iTop\Portal\Helper\RequestManipulatorHelper;
use Combodo\iTop\Portal\Helper\ScopeValidatorHelper;
use Combodo\iTop\Portal\Helper\SecurityHelper;
use Combodo\iTop\Portal\Routing\UrlGenerator;
use Combodo\iTop\Test\UnitTest\ItopDataTestCase;
use DBObject;
use DBObjectSearch;
use MetaModel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use UserRights;

/**
 * @covers \Combodo\iTop\Portal\Controller\ObjectController::CreateFromFactoryAction
 * @since 3.2.5 3.3.2 N°9505
 */
class ObjectControllerDataTest extends ItopDataTestCase
{
	public const CREATE_TEST_ORG = true;

	public static function GetScopeOptions(): array
	{
		return [
			'standard scope' => [false],
			'scope ignoring silos' => [true],
		];
	}

	/**
	 * @dataProvider GetScopeOptions
	 */
	public function testCreateFromFactoryActionWithoutBrick(bool $bAllowAllData): void
	{
		$oOriginObject = $this->CreatePerson(1);
		$sMethodName = self::class.'::CreateTargetFromOrigin';
		$oHelper = $this->createMock(SecurityHelper::class);
		$oHelper->expects($this->once())->method('IsFactoryMethodAllowed')->with($sMethodName)->willReturn(true);
		$aCheckedActions = [];
		$oHelper->expects($this->exactly(2))
			->method('IsActionAllowed')
			->willReturnCallback(static function ($sAction, $sClass, $sId = null) use (&$aCheckedActions) {
				$aCheckedActions[] = [$sAction, $sClass, $sId];

				return true;
			});
		$oScopeHelper = $this->createMock(ScopeValidatorHelper::class);
		$oScopeHelper->expects($this->once())
			->method('IsAllDataAllowedForScope')
			->with(UserRights::ListProfiles(), 'Person')
			->willReturn($bAllowAllData);
		$oController = $this->CreateController($oHelper, $oScopeHelper);
		$oResponse = new Response();
		$oRequest = new Request(['default' => ['caller_id' => $oOriginObject->GetKey()]]);
		$oController->expects($this->once())
			->method('ForwardToRoute')
			->with('p_object_create', ['sObjectClass' => 'UserRequest'], $oRequest->query->all())
			->willReturn($oResponse);

		$this->assertSame(
			$oResponse,
			$oController->CreateFromFactoryAction($oRequest, 'Person', $oOriginObject->GetKey(), base64_encode($sMethodName))
		);
		$this->assertSame(
			[[UR_ACTION_READ, 'Person', $oOriginObject->GetKey()], [UR_ACTION_CREATE, 'UserRequest', null]],
			$aCheckedActions
		);
	}

	public function testCreateFromFactoryActionRequiresTargetCreation(): void
	{
		$oOriginObject = $this->CreatePerson(1);
		$oHelper = $this->createMock(SecurityHelper::class);
		$oHelper->method('IsFactoryMethodAllowed')->willReturn(true);
		$oHelper->method('IsActionAllowed')->willReturnCallback(static fn ($sAction) => $sAction === UR_ACTION_READ);
		$oScopeHelper = $this->createMock(ScopeValidatorHelper::class);
		$oScopeHelper->method('IsAllDataAllowedForScope')->willReturn(false);
		$oController = $this->CreateController($oHelper, $oScopeHelper);
		$oController->expects($this->never())->method('ForwardToRoute');

		try {
			$oController->CreateFromFactoryAction(new Request(), 'Person', $oOriginObject->GetKey(), base64_encode(self::class.'::CreateTargetFromOrigin'));
			$this->fail('A factory must not be used to create an object the user is not allowed to create.');
		} catch (HttpException $oException) {
			$this->assertSame(Response::HTTP_NOT_FOUND, $oException->getStatusCode());
		}
	}

	public static function GetScopeOptionsForOriginOutsideAllowedOrganizations(): array
	{
		return [
			'scope applying silos' => [false],
			'scope ignoring silos' => [true],
		];
	}

	/**
	 * @dataProvider GetScopeOptionsForOriginOutsideAllowedOrganizations
	 */
	public function testCreateFromFactoryActionWithOriginOutsideAllowedOrganizations(bool $bAllowAllData): void
	{
		$oOriginObject = $this->CreatePerson(1, $this->CreateOrganization('UnitTestOrganization2')->GetKey());
		$sLogin = 'portal_user_'.uniqid();
		$oUser = $this->CreateContactlessUser($sLogin, self::$aURP_Profiles['Portal user'], 'Abcdef-123456-Ghi');
		$oAllowedOrgList = $oUser->Get('allowed_org_list');
		$oAllowedOrgList->AddItem(MetaModel::NewObject('URP_UserOrg', ['allowed_org_id' => $this->getTestOrgId()]));
		$oUser->Set('allowed_org_list', $oAllowedOrgList);
		$oUser->DBWrite();
		UserRights::Login($sLogin);
		// The cached query of MetaModel::GetObject() depends on the logged user
		$this->ResetMetaModelQueyCacheGetObject();

		$oHelper = $this->createMock(SecurityHelper::class);
		$oHelper->method('IsFactoryMethodAllowed')->willReturn(true);
		$oHelper->method('IsActionAllowed')->willReturn(true);
		$oScopeHelper = $this->createMock(ScopeValidatorHelper::class);
		$oScopeHelper->method('IsAllDataAllowedForScope')->willReturn($bAllowAllData);
		$oController = $this->CreateController($oHelper, $oScopeHelper);
		$sEncodedMethodName = base64_encode(self::class.'::CreateTargetFromOrigin');

		try {
			if ($bAllowAllData) {
				$oResponse = new Response();
				$oController->expects($this->once())->method('ForwardToRoute')->willReturn($oResponse);

				$this->assertSame($oResponse, $oController->CreateFromFactoryAction(new Request(), 'Person', $oOriginObject->GetKey(), $sEncodedMethodName));

				return;
			}

			$oController->expects($this->never())->method('ForwardToRoute');
			try {
				$oController->CreateFromFactoryAction(new Request(), 'Person', $oOriginObject->GetKey(), $sEncodedMethodName);
				$this->fail('An origin outside the allowed organizations must not be used by a factory when the scope applies silos.');
			} catch (HttpException $oException) {
				$this->assertSame(Response::HTTP_NOT_FOUND, $oException->getStatusCode());
			}
		} finally {
			$this->ResetMetaModelQueyCacheGetObject();
		}
	}

	public function testCreateFromFactoryActionRequiresOriginInScope(): void
	{
		$oOriginObject = $this->CreatePerson(1);
		$oScopeHelper = $this->createMock(ScopeValidatorHelper::class);
		$oScopeHelper->method('GetScopeFilterForProfiles')
			->willReturn(DBObjectSearch::FromOQL('SELECT Person WHERE id != :id', ['id' => $oOriginObject->GetKey()]));
		$oScopeHelper->expects($this->never())->method('IsAllDataAllowedForScope');
		$oHelper = new SecurityHelper($oScopeHelper, $this->createMock(LifecycleValidatorHelper::class), false);
		$oController = $this->CreateController($oHelper, $oScopeHelper);
		$oController->expects($this->never())->method('ForwardToRoute');

		$aInitialCache = SecurityHelper::$aAllowedScopeObjectsCache;
		try {
			SecurityHelper::$aAllowedScopeObjectsCache[UR_ACTION_READ] = [];
			$oController->CreateFromFactoryAction(new Request(), 'Person', $oOriginObject->GetKey(), base64_encode(self::class.'::CreateTargetFromOrigin'));
			$this->fail('An origin outside the portal scope must not be used by a factory.');
		} catch (HttpException $oException) {
			$this->assertSame(Response::HTTP_NOT_FOUND, $oException->getStatusCode());
		} finally {
			SecurityHelper::$aAllowedScopeObjectsCache = $aInitialCache;
		}
	}

	public function testCreateFromFactoryActionWithUnknownOrigin(): void
	{
		$oHelper = $this->createMock(SecurityHelper::class);
		$oHelper->method('IsFactoryMethodAllowed')->willReturn(true);
		$oHelper->method('IsActionAllowed')->willReturn(true);
		$oScopeHelper = $this->createMock(ScopeValidatorHelper::class);
		$oScopeHelper->method('IsAllDataAllowedForScope')->willReturn(false);
		$oController = $this->CreateController($oHelper, $oScopeHelper);
		$oController->expects($this->never())->method('ForwardToRoute');

		try {
			$oController->CreateFromFactoryAction(new Request(), 'Person', '999999999', base64_encode(self::class.'::CreateTargetFromOrigin'));
			$this->fail('An unknown origin must not be used by a factory.');
		} catch (HttpException $oException) {
			$this->assertSame(Response::HTTP_NOT_FOUND, $oException->getStatusCode());
		}
	}

	public function testCreateFromFactoryActionWithInvalidTarget(): void
	{
		$oOriginObject = $this->CreatePerson(1);
		$oHelper = $this->createMock(SecurityHelper::class);
		$oHelper->method('IsFactoryMethodAllowed')->willReturn(true);
		$oHelper->method('IsActionAllowed')->willReturn(true);
		$oScopeHelper = $this->createMock(ScopeValidatorHelper::class);
		$oScopeHelper->method('IsAllDataAllowedForScope')->willReturn(false);
		$oController = $this->CreateController($oHelper, $oScopeHelper);
		$oController->expects($this->never())->method('ForwardToRoute');

		try {
			$oController->CreateFromFactoryAction(new Request(), 'Person', $oOriginObject->GetKey(), base64_encode(self::class.'::CreateInvalidTargetFromOrigin'));
			$this->fail('A factory must return an object.');
		} catch (HttpException $oException) {
			$this->assertSame(Response::HTTP_INTERNAL_SERVER_ERROR, $oException->getStatusCode());
		}
	}

	public function testIsFactoryMethodAllowedForDatamodelFactory(): void
	{
		if (!method_exists('Ticket', 'CreateFromServiceSubcategory')) {
			$this->markTestSkipped('The itop-full-itil module is not installed.');
		}

		$oHelper = new SecurityHelper(
			$this->createMock(ScopeValidatorHelper::class),
			$this->createMock(LifecycleValidatorHelper::class),
			false
		);

		$this->assertTrue($oHelper->IsFactoryMethodAllowed('\\Ticket::CreateFromServiceSubcategory'));
	}

	#[PortalObjectFactory]
	public static function CreateTargetFromOrigin(DBObject $oOriginObject): DBObject
	{
		self::assertInstanceOf(\Person::class, $oOriginObject);
		self::assertSame('Person_1', $oOriginObject->Get('name'));

		return new \UserRequest();
	}

	#[PortalObjectFactory]
	public static function CreateInvalidTargetFromOrigin(DBObject $oOriginObject)
	{
		return null;
	}

	private function CreateController(SecurityHelper $oHelper, ScopeValidatorHelper $oScopeHelper): ObjectController
	{
		return $this->getMockBuilder(ObjectController::class)
			->setConstructorArgs([
				$oHelper,
				$oScopeHelper,
				$this->createMock(RequestManipulatorHelper::class),
				$this->createMock(UrlGenerator::class),
				$this->createMock(BrickCollection::class),
				$this->createMock(ObjectFormHandlerHelper::class),
				$this->createMock(NavigationRuleHelper::class),
				$this->createMock(ContextManipulatorHelper::class),
			])
			->onlyMethods(['ForwardToRoute'])
			->getMock();
	}
}
