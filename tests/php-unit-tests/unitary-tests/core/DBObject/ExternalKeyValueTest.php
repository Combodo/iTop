<?php

// Copyright (c) 2010-2024 Combodo SAS
//
//   This file is part of iTop.
//
//   iTop is free software; you can redistribute it and/or modify
//   it under the terms of the GNU Affero General Public License as published by
//   the Free Software Foundation, either version 3 of the License, or
//   (at your option) any later version.
//
//   iTop is distributed in the hope that it will be useful,
//   but WITHOUT ANY WARRANTY; without even the implied warranty of
//   MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
//   GNU Affero General Public License for more details.
//
//   You should have received a copy of the GNU Affero General Public License
//   along with iTop. If not, see <http://www.gnu.org/licenses/>

namespace Combodo\iTop\Test\UnitTest\Core;

use Combodo\iTop\Test\UnitTest\ItopDataTestCase;

class ExternalKeyValueTest extends ItopDataTestCase
{
	public function testSettingTheSameOrganizationDoesNotChangeTheExternalKey(): void
	{
		$oOrganization = $this->CreateOrganization('Original');
		$oPerson = $this->CreatePerson(1, $oOrganization->GetKey());
		$oOrganization->SetKey((string)$oOrganization->GetKey());

		$oPerson->Set('org_id', $oOrganization->GetKey());
		static::assertArrayNotHasKey('org_id', $oPerson->ListChanges());

		$oPerson->Set('org_id', $oOrganization);
		static::assertArrayNotHasKey('org_id', $oPerson->ListChanges());

		$oPerson->Set('org_id', $this->CreateOrganization('Replacement'));
		static::assertArrayHasKey('org_id', $oPerson->ListChanges());
	}
}
