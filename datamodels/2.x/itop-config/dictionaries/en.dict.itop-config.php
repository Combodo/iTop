<?php

/**
 * Localized data
 *
 * @copyright Copyright (C) 2010-2024 Combodo SAS
 * @license    https://opensource.org/licenses/AGPL-3.0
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
 * along with iTop. If not, see <http://www.gnu.org/licenses/>
 */

Dict::Add('EN US', 'English', 'English', [

	'Menu:ConfigFileEditor' => 'Plain text editor',
	'config-edit-title' => 'Configuration File Editor',
	'config-edit-intro' => 'Be very cautious when editing the configuration file.',
	'config-apply' => 'Apply',
	'config-apply-title' => 'Apply (Ctrl+S)',
	'config-cancel' => 'Reset',
	'config-saved' => 'Successfully recorded.',
	'config-confirm-cancel' => 'Your changes will be lost.',
	'config-no-change' => 'No change: the file has been left unchanged.',
	'config-reverted' => 'The configuration has been reverted.',
	'config-parse-error' => 'Line %2$d: %1$s.<br/>The file has NOT been updated.',
	'config-current-line' => 'Editing line: %1$s',
	'config-saved-warning-db-password' => 'Successfully recorded, but the backup won\'t work due to unsupported characters in the database password.',
	'config-error-transaction' => 'Error: invalid Transaction ID. The configuration was <b>NOT</b> modified.',
	'config-error-file-changed' => 'Error: The Configuration file has changed since you opened it and cannot be saved. Refresh and apply your changes again.',
	'config-not-allowed-in-demo' => 'Sorry, '.ITOP_APPLICATION_SHORT.' is in <b>demonstration mode</b>: the configuration file cannot be edited.',
	'config-interactive-not-allowed' => ITOP_APPLICATION_SHORT." interactive edition of the configuration as been disabled. See <code>'config_editor' => 'disabled'</code> in the configuration file.",
	'config-sensitive-managed-by-sysadmin' => 'Sensitive parameters are now managed by the system administrator and no longer available in the configuration editor.<br>See the documentation to learn more about sensitive configuration and the best practices for tailoring the list of sensitive parameters to your needs.',
	'config-sensitive-shadowed' => 'Some sensitive parameters are present in the general configuration and should be moved to the sensitive configuration file.',
	'config-sensitive-declassified-in-store' => 'Some parameters that are not sensitive are present in the sensitive configuration file and should be moved to the general configuration.',
	'config-sensitive-added-missing-from-store' => 'Some parameters declared as sensitive are not set in the sensitive configuration file, so their default value is used and they should be set there.',
	'config-sensitive-write-refused' => 'Sensitive parameters cannot be set in this editor. The configuration was <b>NOT</b> modified.',
	'config-sensitive-line-shadowed' => 'This sensitive parameter should be managed by the system administrator. It is still read from this file: ask the system administrator to move it to the sensitive configuration file.',
	'config-sensitive-line-declassified' => 'This parameter is not sensitive but is also present in the sensitive configuration file, where it is ignored. Inform the system administrator so that they can move it to the general configuration.',
	'config-sensitive-keys-concerned' => 'Parameters: %1$s',
	'config-sensitive-inform-admin' => 'Inform the system administrator so that they can perform the switch.',
	'config-sensitive-list-title' => 'List of sensitive parameters',
	'config-sensitive-section-core' => 'Core parameters',
	'config-sensitive-line-refused' => 'Sensitive parameters cannot be set in this editor: remove this line.',
	'config-sensitive-env-refused' => 'Error: the configuration references environment or server variables that carry sensitive parameters (or uses $GLOBALS, dynamic variables, or non-literal $_SERVER / $_ENV indexes). The configuration was <b>NOT</b> modified.',
	'config-sensitive-managed-by-sysadmin-title' => 'Sensitive parameters',
	'config-sensitive-separate-file' => 'Sensitive parameters are managed by the system administrator in a separate file and cannot be set in this editor.',
	'config-sensitive-label' => 'Sensitive parameters',
	'config-sensitive-learn-more' => 'Read the documentation',
	'config-sensitive-description:db_host' => 'Host name or address of the database server',
	'config-sensitive-description:db_name' => 'Name of the database',
	'config-sensitive-description:db_user' => 'User account used to connect to the database',
	'config-sensitive-description:db_pwd' => 'Password of the user account used to connect to the database',
	'config-sensitive-description:db_subname' => 'Prefix of the names of the tables in the database',
	'config-sensitive-description:encryption_key' => 'Key used to encrypt the sensitive data stored in the database',
	'config-sensitive-description:allowed_login_types' => 'Authentication methods allowed to log in, separated by |',
	'config-sensitive-excluded' => 'excluded',
	'config-sensitive-added' => 'added',
	'config-sensitive-excluded-tooltip' => 'Excluded by system administrator',
	'config-sensitive-added-tooltip' => 'Added by system administrator',
]);
