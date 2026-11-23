<?php

namespace Combodo\iTop\Test\UnitTest\Webservices;

use Combodo\iTop\Test\UnitTest\ItopTestCase;
use Config;

class SoapServerTest extends ItopTestCase
{
	public function testSoapEndpointIsDisabledByDefault(): void
	{
		$oConfig = new Config();

		$this->assertFalse($oConfig->GetDefault('security.soap.enabled'));
		$this->assertFalse($oConfig->Get('security.soap.enabled'));
	}

	public function testSoapEndpointCanBeEnabledAndDisabled(): void
	{
		$oConfig = new Config();

		$oConfig->Set('security.soap.enabled', true);
		$this->assertTrue($oConfig->Get('security.soap.enabled'));

		$oConfig->Set('security.soap.enabled', false);
		$this->assertFalse($oConfig->Get('security.soap.enabled'));
	}
}
