<?php

namespace Combodo\iTop\Test\UnitTest\Pages;

use Combodo\iTop\Test\UnitTest\ItopDataTestCase;
use ormDocument;

/**
 * @since 3.2.4 N°10361
 */
class AjaxDocumentEndpointTest extends ItopDataTestCase
{
	/**
	 * HTTP requests use a separate database connection.
	 *
	 * @since 3.2.4 N°10361
	 */
	public const USE_TRANSACTION = false;

	/**
	 * @since 3.2.4 N°10361
	 */
	private const AUTHENTICATION_PASSWORD = 'AjaxDocumentEndpointTest-10361!';

	/**
	 * @since 3.2.4 N°10361
	 */
	private const DOCUMENT_CONTENTS = 'AjaxDocumentEndpointTest document contents';

	/**
	 * @since 3.2.4 N°10361
	 */
	private int $iOrganizationId;

	/**
	 * @since 3.2.4 N°10361
	 */
	private int $iContactId;

	/**
	 * @var array<string, int>
	 * @since 3.2.4 N°10361
	 */
	private array $aAttachmentIds;

	/**
	 * @since 3.2.4 N°10361
	 */
	protected function setUp(): void
	{
		parent::setUp();

		// Allow basic authentication so that cURL requests can log in with the test users' credentials,
		// and make sure inline images still require an authenticated user
		$this->BackupConfiguration();
		$this->oiTopConfig->SetAllowedLoginTypes(['basic', 'form']);
		$this->oiTopConfig->Set('security.disable_mandatory_authentication_for_inline_images', false);
		$this->SaveItopConfFile();

		// Single organization shared by both tickets, so that access cannot be denied based on the organization alone
		$this->iOrganizationId = $this->createObject('Organization', [
			'name' => 'AjaxDocumentEndpointTest_'.uniqid(),
		])->GetKey();

		// For each owner, create a contact, a ticket they are the caller of, and an attachment on that ticket:
		// - "own": the test users are linked to this contact, so the portal grants them access to this ticket
		// - "other": another contact of the same organization, whose ticket the portal must not expose to the test users
		$this->aAttachmentIds = [];
		foreach (['own', 'other'] as $sOwner) {
			$iContactId = $this->createObject('Person', [
				'name' => 'AjaxDocumentEndpointTest_'.$sOwner,
				'first_name' => 'Test',
				'org_id' => $this->iOrganizationId,
			])->GetKey();
			if ($sOwner === 'own') {
				$this->iContactId = $iContactId;
			}

			$iTicketId = $this->createObject('UserRequest', [
				'title' => 'AjaxDocumentEndpointTest_'.$sOwner,
				'description' => 'Document download test',
				'org_id' => $this->iOrganizationId,
				'caller_id' => $iContactId,
			])->GetKey();
			$this->aAttachmentIds[$sOwner] = $this->createObject('Attachment', [
				'item_class' => 'UserRequest',
				'item_id' => $iTicketId,
				'item_org_id' => $this->iOrganizationId,
				'contents' => new ormDocument(self::DOCUMENT_CONTENTS, 'text/plain', 'document.txt'),
			])->GetKey();
		}
	}

	/**
	 * @dataProvider DownloadDocumentAccessProvider
	 * @param string[] $aProfiles
	 * @since 3.2.4 N°10361
	 */
	public function testDownloadDocumentAccess(array $aProfiles, string $sOwner, bool $bAllowed): void
	{
		$sLogin = $this->CreateTestUser($aProfiles);
		$sResponse = $this->CallEndpointAsUser('pages/ajax.document.php', $sLogin, [
			'operation' => 'download_document',
			'class' => 'Attachment',
			'field' => 'contents',
			'id' => $this->aAttachmentIds[$sOwner],
		]);

		$sContext = 'User with profiles ['.implode(', ', $aProfiles).'] downloading the attachment of the "'.$sOwner.'" ticket through the backoffice route';
		if ($bAllowed) {
			$this->assertSame(200, $this->aLastCurlGetInfo['http_code'], "$sContext: console users must be able to download the document, the HTTP request should succeed");
			$this->assertSame('text/plain;charset=UTF-8', $this->aLastCurlGetInfo['content_type'], "$sContext: the response should be the document itself, not an HTML page (login form, error page...)");
			$this->assertSame(self::DOCUMENT_CONTENTS, $sResponse, "$sContext: the response body should be the exact contents of the attachment");
		} else {
			$this->assertStringNotContainsString(self::DOCUMENT_CONTENTS, $sResponse, "$sContext: users with the Portal user profile must not get the document from the backoffice route, they must use the portal route which checks their rights on the ticket");
			$this->assertSame(302, $this->aLastCurlGetInfo['http_code'], "$sContext: users with the Portal user profile should be redirected out of the backoffice");
			$this->assertNotEmpty($this->aLastCurlGetInfo['redirect_url'], "$sContext: the redirection should point to a location (the portal) the user is allowed to access");
		}
	}

	/**
	 * @return array<string, array{string[], string, bool}>
	 * @since 3.2.4 N°10361
	 */
	public function DownloadDocumentAccessProvider(): array
	{
		return [
			'Portal user, own ticket' => [['Portal user'], 'own', false],
			'Portal user, other ticket' => [['Portal user'], 'other', false],
			'Portal and console profiles' => [['Portal user', 'Service Desk Agent'], 'other', false],
			'Console user, own ticket' => [['Service Desk Agent'], 'own', true],
			'Console user, other ticket' => [['Service Desk Agent'], 'other', true],
			'Administrator' => [['Administrator'], 'other', true],
		];
	}

	/**
	 * @dataProvider PortalUserAttachmentAccessProvider
	 * @since 3.2.4 N°10361
	 */
	public function testPortalUserAttachmentAccess(string $sOwner, int $iExpectedHttpCode): void
	{
		$sLogin = $this->CreateTestUser(['Portal user']);
		$sResponse = $this->CallEndpointAsUser(
			'pages/exec.php/object/attachment/download/'.$this->aAttachmentIds[$sOwner],
			$sLogin,
			[
				'exec_module' => 'itop-portal-base',
				'exec_page' => 'index.php',
				'portal_id' => 'itop-portal',
			]
		);

		$sContext = 'Portal user downloading the attachment of the "'.$sOwner.'" ticket through the portal route';
		if ($iExpectedHttpCode === 200) {
			$this->assertSame($iExpectedHttpCode, $this->aLastCurlGetInfo['http_code'], "$sContext: the portal must let users download attachments of the tickets they can see");
			$this->assertSame(self::DOCUMENT_CONTENTS, $sResponse, "$sContext: the response body should be the exact contents of the attachment");
		} else {
			$this->assertSame($iExpectedHttpCode, $this->aLastCurlGetInfo['http_code'], "$sContext: the portal must not expose attachments of tickets the user cannot see, even within the same organization");
			$this->assertStringNotContainsString(self::DOCUMENT_CONTENTS, $sResponse, "$sContext: the response must not contain the attachment contents");
		}
	}

	/**
	 * @return array<string, array{string, int}>
	 * @since 3.2.4 N°10361
	 */
	public function PortalUserAttachmentAccessProvider(): array
	{
		return [
			'Own ticket' => ['own', 200],
			'Other ticket in the same organization' => ['other', 404],
		];
	}

	/**
	 * @since 3.2.4 N°10361
	 */
	public function testPortalUserCanDownloadInlineImage(): void
	{
		$sLogin = $this->CreateTestUser(['Portal user']);
		$sSecret = bin2hex(random_bytes(16));
		$sImageContents = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aWHsAAAAASUVORK5CYII=');
		$iImageId = $this->createObject('InlineImage', [
			'item_class' => 'UserRequest',
			'item_org_id' => $this->iOrganizationId,
			'contents' => new ormDocument($sImageContents, 'image/png', 'image.png'),
			'secret' => $sSecret,
		])->GetKey();

		$sResponse = $this->CallEndpointAsUser('pages/ajax.document.php', $sLogin, [
			'operation' => 'download_inlineimage',
			'id' => $iImageId,
			's' => $sSecret,
		]);

		$sContext = 'Portal user downloading an inline image with its secret through the backoffice route';
		$this->assertSame(200, $this->aLastCurlGetInfo['http_code'], "$sContext: inline images are displayed in the portal too, so the download_inlineimage operation must stay available to portal users");
		$this->assertSame('image/png', $this->aLastCurlGetInfo['content_type'], "$sContext: the response should be the image itself, not an HTML page (login form, redirection...)");
		$this->assertSame($sImageContents, $sResponse, "$sContext: the response body should be the exact contents of the inline image");
	}

	/**
	 * @param string[] $aProfiles
	 * @since 3.2.4 N°10361
	 */
	private function CreateTestUser(array $aProfiles): string
	{
		$sLogin = 'AjaxDocumentEndpointTest_'.uniqid();
		$oUser = $this->CreateUser($sLogin, self::$aURP_Profiles[$aProfiles[0]], self::AUTHENTICATION_PASSWORD, $this->iContactId);
		foreach (array_slice($aProfiles, 1) as $sProfile) {
			$this->AddProfileToUser($oUser, self::$aURP_Profiles[$sProfile]);
		}
		$this->createObject('URP_UserOrg', [
			'userid' => $oUser->GetKey(),
			'allowed_org_id' => $this->iOrganizationId,
		]);

		return $sLogin;
	}

	/**
	 * @param array<string, int|string> $aQueryParams
	 * @since 3.2.4 N°10361
	 */
	private function CallEndpointAsUser(string $sUri, string $sLogin, array $aQueryParams): string
	{
		return $this->CallItopUri(
			$sUri.'?'.http_build_query($aQueryParams),
			[],
			[
				CURLOPT_CUSTOMREQUEST => 'GET',
				CURLOPT_FOLLOWLOCATION => false,
				CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
				CURLOPT_USERPWD => $sLogin.':'.self::AUTHENTICATION_PASSWORD,
			]
		);
	}
}
