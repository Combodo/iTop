<?php

/**
 * Copyright (C) 2013-2026 Combodo SAS
 *
 * This file is part of iTop.
 *
 * iTop is free software; you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * iTop is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 */

namespace Combodo\iTop\Portal\Attribute;

use Attribute;

/**
 * Marks a public static method as usable by the portal as a factory (`factory_method` of a "create from this" action of a browse brick).
 *
 * Only the methods carrying this attribute can be executed by the portal.
 *
 * @since 3.2.5 3.3.2 N°9505
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class PortalObjectFactory
{
}
