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
	'config-sensitive-managed-by-sysadmin' => 'Sensitive parameters are now managed by the system administrator and no longer available in the configuration editor.<br>See the documentation to adjust the sensitive list to your need.',
	'config-sensitive-shadowed' => 'The configuration file still contains sensitive parameters: %1$s. They are still read from this file (a warning is logged), highlighted in the editor with a warning icon and kept when saving, so that no value is lost. Ask the system administrator to move them to the sensitive configuration file (run the setup, or <code>php setup/validate-sensitive-config.php --fix --env=%2$s</code>).',
	'config-sensitive-declassified-in-store' => 'The following parameters are not (or no longer) classified as sensitive but are still present in sensitive-config-itop.yml and ignored there: %1$s. Ask the system administrator to reconcile the configuration files with <code>php setup/validate-sensitive-config.php --fix --env=%2$s</code>. Saving this editor will not reconcile the YAML file.',
	'config-sensitive-added-missing-from-store' => 'The following parameters are declared sensitive in sensitive.parameters.env.local but are not set in sensitive-config-itop.yml: %1$s. Their default value is used. Ask the system administrator to set them in the sensitive configuration file of the %2$s environment, or to remove them from sensitive.parameters.env.local.',
	'config-sensitive-write-refused' => 'Error: sensitive parameters cannot be set in this editor: %1$s. The configuration was <b>NOT</b> modified.',
	'config-sensitive-line-shadowed' => 'This sensitive parameter should be managed by the system administrator. It is still read from this file: ask the system administrator to move it to the sensitive configuration file.',
	'config-sensitive-line-refused' => 'Sensitive parameters cannot be set in this editor: remove this line.',
	'config-sensitive-env-refused' => 'Error: the configuration references environment or server variables that carry sensitive parameters (or uses $GLOBALS, dynamic variables, or non-literal $_SERVER / $_ENV indexes). The configuration was <b>NOT</b> modified.',
	'config-sensitive-managed-by-sysadmin-title' => 'Sensitive parameters',
	'config-sensitive-separate-file' => 'Sensitive parameters are managed by the system administrator in a separate file and cannot be set in this editor.',
	'config-sensitive-label' => 'Sensitive parameters',
	'config-sensitive-learn-more' => 'Learn more',
	'config-sensitive-description:db_host' => 'Host name or address of the database server',
	'config-sensitive-description:db_name' => 'Name of the database',
	'config-sensitive-description:db_user' => 'User account used to connect to the database',
	'config-sensitive-description:db_pwd' => 'Password of the user account used to connect to the database',
	'config-sensitive-description:db_subname' => 'Prefix of the names of the tables in the database',
	'config-sensitive-description:encryption_key' => 'Key used to encrypt the sensitive data stored in the database',
	'config-sensitive-description:allowed_login_types' => 'Authentication methods allowed to log in, separated by |',
	'config-sensitive-excluded' => 'excluded',
	'config-sensitive-added' => 'included',
]);
