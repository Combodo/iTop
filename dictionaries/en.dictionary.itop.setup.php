<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     https://opensource.org/licenses/AGPL-3.0
 */

// Return the entries as well so setup can load them before dictionaries are compiled.
Dict::Add('EN US', 'English', 'English', $aEntries = [
	'Setup:SensitiveConfig:Section' => 'Sensitive parameters',
	'Setup:SensitiveConfig:Explanation' => 'The sensitive parameters of the application (database password, encryption key, ...) are now stored in a separate file, outside of the configuration file. This file is under the responsibility of the system administrator.',
	'Setup:SensitiveConfig:ShowParameters' => 'See the list of parameters concerned',
	'Setup:SensitiveConfig:Path:Label' => 'Location of the sensitive parameters file:',
	'Setup:SensitiveConfig:Path:Invalid' => 'The location of the sensitive parameters file contains invalid characters.',
	'Setup:SensitiveConfig:Path:NotAbsolute' => 'The location of the sensitive parameters file must be an absolute path.',
	'Setup:SensitiveConfig:Path:NotReadable' => 'The sensitive parameters file <b>%1$s</b> exists but cannot be read by the web server user.',
	'Setup:SensitiveConfig:Path:NotWritable' => 'The sensitive parameters file <b>%1$s</b> cannot be created: the web server user has no write access to its directory.',
	'Setup:SensitiveConfig:Email:Label' => 'System administrator email(s) (optional, comma separated):',
	'Setup:SensitiveConfig:Email:Invalid' => 'Invalid email address: %1$s.',
	'Setup:SensitiveConfig:Modal:Title' => 'Sensitive parameters',
	'Setup:SensitiveConfig:Modal:Intro' => 'The values of the following parameters are stored in a separate file managed by the system administrator (module parameters apply only when the module is installed):',
	'Setup:SensitiveConfig:Modal:Documentation' => 'Read the documentation',
	'Setup:SensitiveConfig:Modal:Close' => 'Close',
	'Setup:SensitiveConfig:Check:Missing' => 'The sensitive parameters file <b>%1$s</b> does not exist (anymore), and the following sensitive parameters are not in the configuration file either: <code>%2$s</code>. Restore the file, or ask the system administrator to provide it, before running the setup.',
	'Setup:SensitiveConfig:Check:Incomplete' => 'The sensitive parameters file does not contain the following parameters, which are only defined in the configuration file: <code>%1$s</code>. They are still read from the configuration file (a warning is logged) and kept there, as the setup cannot add them to the sensitive parameters file. Ask the system administrator to move them (command: <code>%2$s</code>).',
	'Setup:SensitiveConfig:Check:WillBeAdded' => 'The following sensitive parameters are only defined in the configuration file: <code>%2$s</code>. The setup will add them to the sensitive parameters file <b>%1$s</b>.',
	'Setup:SensitiveConfig:Check:InvalidLocation' => 'Invalid location of the sensitive configuration file: %1$s.',
	'Setup:SensitiveConfig:Check:DBConflict' => 'The sensitive configuration file already defines different values for the following database parameters: %1$s. Enter the values it contains, or remove this file before a new installation.',
	'Setup:SensitiveConfig:DBParameters' => 'The database parameters are read on the server from the existing configuration and will be moved to the sensitive parameters file, which is managed by the system administrator. They are not displayed.',
	'Setup:SensitiveConfig:Mail:Subject' => '%1$s: instructions about the sensitive parameters file',
	'Setup:SensitiveConfig:Mail:Body' => 'Hello,'."\n\n"
		.'The setup of %1$s has just moved the sensitive parameters of the application (database password, encryption key, ...) to a separate file. This file is under the responsibility of the system administrator.'."\n\n"
		.'Sensitive parameters file: %2$s'."\n"
		.'File defining its location: %3$s'."\n"
		.'Parameters concerned: %4$s'."\n\n"
		.'Please make sure that this file is backed up and protected, and that the web server user can read it. Suggested commands:'."\n"
		.'%5$s'."\n\n"
		.'Documentation: %6$s',
	'Setup:SensitiveConfig:ListChanged:Mail:Subject' => '%1$s: the list of sensitive parameters has changed',
	'Setup:SensitiveConfig:ListChanged:Mail:Body' => 'Hello,'."\n\n"
		.'The setup of %1$s has detected a change in the list of sensitive parameters of the application. These parameters are stored in a separate file, which is under the responsibility of the system administrator.'."\n\n"
		.'Sensitive parameters file: %2$s'."\n"
		.'File defining its location: %3$s'."\n\n"
		.'Sensitive parameters (new ones are marked %4$s):'."\n"
		.'%5$s'."\n"
		.'%6$s'."\n"
		.'Please make sure that the new parameters are defined in the sensitive parameters file, that this file is backed up and protected, and that the web server user can read it. Suggested commands:'."\n"
		.'%7$s'."\n\n"
		.'Documentation: %8$s',
	'Setup:SensitiveConfig:ListChanged:Mail:New' => 'NEW',
	'Setup:SensitiveConfig:ListChanged:Mail:Removed' => 'No longer sensitive by default: %1$s',
	'Setup:SensitiveConfig:Editor:Mail:Subject' => '%1$s: sensitive parameters need your attention',
	'Setup:SensitiveConfig:Editor:Mail:Body' => 'Hello,'."\n\n"
		.'The general configuration editor of %1$s has detected sensitive parameters that need the attention of the system administrator. Only the names of the parameters are given here, never their values.'."\n\n"
		.'Sensitive parameters file: %2$s'."\n"
		.'File defining its location: %3$s'."\n\n"
		.'%4$s'."\n\n"
		.'To solve this, run the setup again, or run the following command from the root directory of the application:'."\n"
		.'%5$s'."\n\n"
		.'Documentation: %6$s',
	'Setup:SensitiveConfig:Editor:Mail:InConfigFile' => 'Sensitive parameters still defined in the configuration file, to be moved to the sensitive parameters file: %1$s',
	'Setup:SensitiveConfig:Editor:Mail:Declassified' => 'Parameters no longer sensitive but still present in the sensitive parameters file, where they are ignored: %1$s',
]);

return $aEntries;
