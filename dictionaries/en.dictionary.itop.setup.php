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
	'Setup:SensitiveConfig:Path:Locked' => 'The sensitive parameters file already exists: its location can no longer be changed from the setup.',
	'Setup:SensitiveConfig:Path:Invalid' => 'The location of the sensitive parameters file contains invalid characters.',
	'Setup:SensitiveConfig:Path:NotAbsolute' => 'The location of the sensitive parameters file must be an absolute path.',
	'Setup:SensitiveConfig:Path:NotReadable' => 'The sensitive parameters file <b>%1$s</b> exists but cannot be read by the web server user.',
	'Setup:SensitiveConfig:Path:NotWritable' => 'The sensitive parameters file <b>%1$s</b> cannot be created: the web server user has no write access to its directory.',
	'Setup:SensitiveConfig:Modal:Title' => 'Sensitive parameters',
	'Setup:SensitiveConfig:Modal:Intro' => 'The values of the following parameters are stored in a separate file managed by the system administrator (module parameters apply only when the module is installed):',
	'Setup:SensitiveConfig:Modal:Documentation' => 'Read the documentation',
	'Setup:SensitiveConfig:Modal:Close' => 'Close',
	'Setup:SensitiveConfig:Check:Missing' => 'The sensitive parameters file <b>%1$s</b> does not exist (anymore), and the following sensitive parameters are not in the configuration file either: <code>%2$s</code>. Restore the file, or ask the system administrator to provide it, before running the setup.',
	'Setup:SensitiveConfig:Check:Incomplete' => 'The sensitive parameters file does not contain the following parameters, which are only defined in the configuration file: <code>%1$s</code>. They are still read from the configuration file (a warning is logged) and kept there, as the setup cannot add them to the sensitive parameters file. Ask the system administrator to move them (command: <code>%2$s</code>).',
	'Setup:SensitiveConfig:Check:WillBeAdded' => 'The following sensitive parameters are only defined in the configuration file: <code>%2$s</code>. The setup will add them to the sensitive parameters file <b>%1$s</b>.',
	'Setup:SensitiveConfig:Check:Writable' => 'The sensitive parameters file can be modified by the web server user, and thus by the setup. It should be read-only for this user. Ask the system administrator to protect it.',
	'Setup:SensitiveConfig:Check:OverridesWritable' => 'The sensitive parameters classification file (data/sensitive.parameters.env.local) can be modified by the web server user. It locates the sensitive parameters file and selects the protected parameters: it should be read-only for this user. Ask the system administrator to protect it.',
	'Setup:SensitiveConfig:Check:InvalidLocation' => 'Invalid location of the sensitive configuration file: %1$s.',
	'Setup:SensitiveConfig:Check:DBConflict' => 'The sensitive configuration file already defines different values for the following database parameters: %1$s. Enter the values it contains, or remove this file before a new installation.',
	'Setup:SensitiveConfig:Done:NotMoved' => 'The sensitive parameters file cannot be updated by the setup. The following sensitive parameters have been written in the configuration file instead: <code>%1$s</code>. Before entering their actual values, ask the system administrator to move them (command: <code>%2$s</code>).',
	'Setup:SensitiveConfig:DBParameters' => 'The database parameters are read on the server from the existing configuration and will be moved to the sensitive parameters file, which is managed by the system administrator. They are not displayed.',
]);

return $aEntries;
