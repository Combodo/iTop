<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     https://opensource.org/licenses/AGPL-3.0
 */

// Return the entries as well so setup can load them before dictionaries are compiled.
Dict::Add('EN US', 'English', 'English', $aEntries = [
	'Setup:SensitiveConfig:Title' => 'Separate administration of sensitive configuration',
	'Setup:SensitiveConfig:Active' => 'Separate configuration is enabled. The classified parameters are read from the dedicated YAML file, not from config-itop.php, and cannot be viewed or modified in the iTop configuration editor.',
	'Setup:SensitiveConfig:NewInstallation' => 'For this new installation, setup will automatically create a dedicated YAML file for sensitive configuration. The classified parameters will no longer be viewable or editable in the iTop configuration editor.',
	'Setup:SensitiveConfig:OptIn' => 'Separate sensitive configuration is now available and recommended for existing installations. This upgrade does not enable it automatically: without the YAML file, the current configuration behavior remains unchanged.',
	'Setup:SensitiveConfig:Responsibility' => 'Contact your system administrator to organize the switch or confirm the handover. Once enabled, managing these parameters is the responsibility of the system administrator with filesystem access, not the functional iTop administrator.',
	'Setup:SensitiveConfig:Parameters' => 'Parameters classified as sensitive, including local overrides (module parameters apply only when the module is installed): <code>%1$s</code>.',
	'Setup:SensitiveConfig:Path' => 'Dedicated YAML file for this environment: <code>%1$s</code>. Its root directory can be changed with <code>ITOP_SENSITIVE_CONFIG_PATH=&lt;absolute path&gt;</code> in <code>data/sensitive.parameters.env.local</code>; the environment subdirectory is always retained.',
	'Setup:SensitiveConfig:Activation' => 'To switch, ask the system administrator to prepare the destination directory and run <code>php setup/validate-sensitive-config.php --fix --env=%1$s</code> with the same path setting as the application. The command displays a plan, creates backups and requires explicit <code>APPLY</code> confirmation before activating the mode.',
	'Setup:SensitiveConfig:Check:Exists' => 'The sensitive configuration file <b>%1$s</b> exists: separate administration of sensitive configuration is enabled.',
	'Setup:SensitiveConfig:Check:Writable' => 'The sensitive configuration file <b>%1$s</b> can be created by the application.',
	'Setup:SensitiveConfig:Check:NotWritable' => 'The sensitive configuration file <b>%1$s</b> cannot be written by the application: its directory is not writable. A new installation will keep the sensitive parameters in config-itop.php. Ask the system administrator to make the directory writable during the setup, or to enable separate configuration afterwards with <code>php setup/validate-sensitive-config.php --fix --env=%2$s</code>.',
	'Setup:SensitiveConfig:Check:InvalidLocation' => 'Invalid location of the sensitive configuration file: %1$s.',
	'Setup:SensitiveConfig:DBParameters' => 'The database parameters are read on the server from the existing configuration: they are managed by the system administrator and are not displayed.',
]);

return $aEntries;
