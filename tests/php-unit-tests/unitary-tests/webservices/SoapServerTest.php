<?php

namespace Combodo\iTop\Test\UnitTest\Webservices;

use Combodo\iTop\Test\UnitTest\ItopDataTestCase;
use Config;

class SoapServerTest extends ItopDataTestCase
{
	public const USE_TRANSACTION = false;
	public const AUTHENTICATION_PASSWORD = 'tagada-Secret,007';

	protected function setUp(): void
	{
		parent::setUp();
		$this->BackupConfiguration();
	}

	protected function tearDown(): void
	{
		$this->RestoreConfiguration();
		parent::tearDown();
	}

	public function testSoapEndpointIsDisabledByDefault(): void
	{
		$oConfig = new Config();

		$this->assertFalse($oConfig->GetDefault('security.disable_soap_endpoint_blocking'));
		$this->assertFalse($oConfig->Get('security.disable_soap_endpoint_blocking'));
	}

	public function testSoapEndpointCanBeEnabledAndDisabled(): void
	{
		$oConfig = new Config();

		$oConfig->Set('security.disable_soap_endpoint_blocking', true);
		$this->assertTrue($oConfig->Get('security.disable_soap_endpoint_blocking'));

		$oConfig->Set('security.disable_soap_endpoint_blocking', false);
		$this->assertFalse($oConfig->Get('security.disable_soap_endpoint_blocking'));
	}

	/**
	 * @dataProvider DisabledSoapEndpointProvider
	 */
	public function testDisabledSoapEndpointReturnsForbidden(string $sQueryString, bool $bPost): void
	{
		$this->SetSoapEnabled(false);

		$sEnvelope = $bPost ? $this->GetSearchObjectsEnvelope('login', 'pwd', 'SELECT Organization') : null;
		$sOutput = $this->CallSoapServer($sQueryString, $sEnvelope);

		$this->assertSame(403, $this->aLastCurlGetInfo['http_code']);
		$this->assertSame('', $sOutput, 'A disabled SOAP endpoint must not return any content');
	}

	public function DisabledSoapEndpointProvider(): array
	{
		return [
			'GET without service category'          => ['', false],
			'GET with a valid service category'     => ['service_category=BasicServices', false],
			'GET with an invalid service category'  => ['service_category=NotAClass', false],
			'POST without service category'         => ['', true],
			'POST with a valid service category'    => ['service_category=BasicServices', true],
			'POST with an invalid service category' => ['service_category=NotAClass', true],
		];
	}

	public function testEnabledSoapEndpointListsFunctionsOnGet(): void
	{
		$this->SetSoapEnabled(true);

		$sOutput = $this->CallSoapServer();

		$this->assertSame(200, $this->aLastCurlGetInfo['http_code']);
		$this->assertStringContainsString('This SOAP server can handle the following functions', $sOutput);
		$this->assertStringContainsString('<li>SearchObjects</li>', $sOutput);
		$this->assertStringContainsString('webservices/itop.wsdl.php', $sOutput);
	}

	public function testEnabledSoapEndpointReturnsFailedLoginOnWrongCredentials(): void
	{
		$this->SetSoapEnabled(true);

		$sOutput = $this->CallSoapServer('', $this->GetSearchObjectsEnvelope('unknown-login', 'wrong-password', 'SELECT Organization'));

		$this->assertSame(200, $this->aLastCurlGetInfo['http_code']);
		$this->assertStringNotContainsString('Fault>', $sOutput);
		$this->assertMatchesRegularExpression('#<status[^>]*>false</status>#', $sOutput);
		$this->assertStringContainsString("Wrong credentials: 'unknown-login'", $sOutput);
	}

	public function testEnabledSoapEndpointReturnsErrorOnInvalidOQL(): void
	{
		$this->SetSoapEnabled(true);
		$sLogin = uniqid('SoapServerTest');
		$this->CreateContactlessUser($sLogin, self::$aURP_Profiles['Administrator'], self::AUTHENTICATION_PASSWORD);

		$sOutput = $this->CallSoapServer('', $this->GetSearchObjectsEnvelope($sLogin, self::AUTHENTICATION_PASSWORD, 'SELECT NotAClass'));

		$this->assertSame(200, $this->aLastCurlGetInfo['http_code']);
		$this->assertMatchesRegularExpression('#<status[^>]*>false</status>#', $sOutput);
		$this->assertStringNotContainsString('Wrong credentials', $sOutput);
	}

	public function testEnabledSoapEndpointReturnsSuccessOnValidRequest(): void
	{
		$this->SetSoapEnabled(true);
		$sLogin = uniqid('SoapServerTest');
		$this->CreateContactlessUser($sLogin, self::$aURP_Profiles['Administrator'], self::AUTHENTICATION_PASSWORD);

		$sOutput = $this->CallSoapServer('', $this->GetSearchObjectsEnvelope($sLogin, self::AUTHENTICATION_PASSWORD, 'SELECT Organization'));

		$this->assertSame(200, $this->aLastCurlGetInfo['http_code']);
		$this->assertMatchesRegularExpression('#<status[^>]*>true</status>#', $sOutput);
	}

	/**
	 * @dataProvider InvalidServiceCategoryProvider
	 */
	public function testEnabledSoapEndpointRejectsInvalidServiceCategory(string $sServiceCategory): void
	{
		$this->SetSoapEnabled(true);

		$sOutput = $this->CallSoapServer(
			'service_category='.$sServiceCategory,
			$this->GetSearchObjectsEnvelope('login', 'pwd', 'SELECT Organization')
		);

		$this->assertSame(500, $this->aLastCurlGetInfo['http_code']);
		$this->assertStringContainsString('Fault>', $sOutput);
		$this->assertStringContainsString('<faultcode>WSDL</faultcode>', $sOutput, 'The WSDL of an invalid service category cannot be loaded');
	}

	public function InvalidServiceCategoryProvider(): array
	{
		return [
			'not a PHP class'                        => ['NotAClass'],
			'class not derived from WebServicesBase' => ['stdClass'],
		];
	}

	public function testSoapEndpointSwitchedBackToDisabledReturnsForbidden(): void
	{
		$this->SetSoapEnabled(true);
		$this->CallSoapServer();
		$this->assertSame(200, $this->aLastCurlGetInfo['http_code']);

		$this->SetSoapEnabled(false);
		$sOutput = $this->CallSoapServer();
		$this->assertSame(403, $this->aLastCurlGetInfo['http_code']);
		$this->assertSame('', $sOutput);
	}

	private function SetSoapEnabled(bool $bEnabled): void
	{
		$this->oiTopConfig->Set('security.disable_soap_endpoint_blocking', $bEnabled, 'SoapServerTest');
		$this->SaveItopConfFile();
	}

	/**
	 * @param string $sQueryString
	 * @param string|null $sSoapEnvelope POST body; the request is a GET when null
	 *
	 * @return string Response body (HTTP info is available in $this->aLastCurlGetInfo)
	 */
	private function CallSoapServer(string $sQueryString = '', ?string $sSoapEnvelope = null): string
	{
		// ItopTestCase::CallUrl() cannot send a raw body nor force a GET: the request is built here
		$sUrl = rtrim(\MetaModel::GetConfig()->Get('app_root_url'), '/').'/webservices/soapserver.php'.($sQueryString === '' ? '' : '?'.$sQueryString);

		$ch = curl_init($sUrl);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
		if ($sSoapEnvelope !== null) {
			curl_setopt($ch, CURLOPT_POST, true);
			curl_setopt($ch, CURLOPT_POSTFIELDS, $sSoapEnvelope);
			curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: text/xml; charset=utf-8', 'SOAPAction: ""']);
		}

		$sOutput = curl_exec($ch);
		$this->aLastCurlGetInfo = curl_getinfo($ch);
		if (PHP_VERSION_ID < 80000) {
			curl_close($ch);
		}

		return (string)$sOutput;
	}

	private function GetSearchObjectsEnvelope(string $sLogin, string $sPassword, string $sOQL): string
	{
		$sArguments = sprintf(
			'<sLogin>%s</sLogin><sPassword>%s</sPassword><sOQL>%s</sOQL>',
			htmlspecialchars($sLogin, ENT_XML1),
			htmlspecialchars($sPassword, ENT_XML1),
			htmlspecialchars($sOQL, ENT_XML1)
		);

		return '<?xml version="1.0" encoding="UTF-8"?>'
			.'<SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ns1="http://www.combodo.com/itop">'
			.'<SOAP-ENV:Body><ns1:SearchObjects>'.$sArguments.'</ns1:SearchObjects></SOAP-ENV:Body>'
			.'</SOAP-ENV:Envelope>';
	}
}
