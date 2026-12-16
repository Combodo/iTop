<?php

namespace Combodo\iTop\Core\Email;

use Combodo\iTop\Portal\Attribute\PortalFactory;

class EmailFactory
{
	public static function GetMailer()
	{
		return EMailSymfony::GetMailer();
	}

	#[PortalFactory]
	public static function LaNouvelle()
	{
		return new \UserRequest();
	}
}
