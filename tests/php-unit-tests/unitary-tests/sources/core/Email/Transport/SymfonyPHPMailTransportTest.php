<?php

use Combodo\iTop\Core\Email\Transport\SymfonyPHPMailTransport;
use Combodo\iTop\Test\UnitTest\ItopTestCase;
use Symfony\Component\Mime\Email;

class SymfonyPHPMailTransportTest extends ItopTestCase
{
	public function testPrepareMustNotThrowErrorWhenToHeaderIsMissing(): void
	{
		$oEmail = (new Email())
			->from('sender@example.com')
			->cc('cc1@example.com', 'cc2@example.com')
			->text('Body');

		$oTransport = new SymfonyPHPMailTransport();

		$oTransport->prepareTo($oEmail);
		$this->assertTrue(true); // if no error is thrown, the test passes

	}

	public function testPrepareHeadersMustKeepBccRecipients(): void
	{
		$oEmail = (new Email())
			->from('sender@example.com')
			->to('to@example.com')
			->bcc('bcc1@example.com', 'bcc2@example.com')
			->text('Body');

		$oTransport = new SymfonyPHPMailTransport();

		$this->assertStringContainsString("\r\nBcc: bcc1@example.com, bcc2@example.com", $oTransport->prepareHeaders($oEmail));
	}

	public function testPrepareMustKeepBccRecipientsWhenThereIsNoToHeader(): void
	{
		$oEmail = (new Email())
			->from('sender@example.com')
			->bcc('bcc@example.com')
			->text('Body');

		$oTransport = new SymfonyPHPMailTransport();

		$this->assertSame('', $oTransport->prepareTo($oEmail));
		$this->assertStringContainsString("\r\nBcc: bcc@example.com", $oTransport->prepareHeaders($oEmail));
	}

	public function testPrepareHeadersMustNotAddBccWhenThereIsNone(): void
	{
		$oEmail = (new Email())
			->from('sender@example.com')
			->to('to@example.com')
			->text('Body');

		$oTransport = new SymfonyPHPMailTransport();

		$this->assertStringNotContainsString('Bcc:', $oTransport->prepareHeaders($oEmail));
	}
}
