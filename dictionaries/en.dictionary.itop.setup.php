<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     https://opensource.org/licenses/AGPL-3.0
 */

// Return the entries as well so setup can load them before dictionaries are compiled.
Dict::Add('EN US', 'English', 'English', $aEntries = [
	'Setup:SensitiveConfig:Check:Missing' => 'The sensitive parameters file <b>%1$s</b> does not exist (anymore), and the following sensitive parameters are not in the configuration file either: <code>%2$s</code>. Restore the file, or ask the system administrator to provide it, before running the setup.',
	'Setup:SensitiveConfig:Check:Incomplete' => 'The sensitive parameters file does not contain the following parameters, which are only defined in the configuration file: <code>%1$s</code>. They are still read from the configuration file (a warning is logged) and kept there, as the setup cannot add them to the sensitive parameters file. Ask the system administrator to move them (command: <code>%2$s</code>).',
	'Setup:SensitiveConfig:Check:WillBeAdded' => 'The following sensitive parameters are only defined in the configuration file: <code>%2$s</code>. The setup will add them to the sensitive parameters file <b>%1$s</b>.',
	'Setup:SensitiveConfig:Check:InvalidLocation' => 'Invalid location of the sensitive configuration file: %1$s.',
	'Setup:SensitiveConfig:DBParameters' => 'The database parameters are read on the server from the existing configuration: they are managed by the system administrator and are not displayed.',
]);

return $aEntries;
