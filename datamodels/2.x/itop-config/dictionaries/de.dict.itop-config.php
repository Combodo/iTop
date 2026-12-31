<?php

/**
 * Localized data
 *
 * @copyright Copyright (C) 2010-2024 Combodo SAS
 * @license    https://opensource.org/licenses/AGPL-3.0
 *
 */
/**
 * @author ITOMIG GmbH <martin.raenker@itomig.de>
 *
 */
Dict::Add('DE DE', 'German', 'Deutsch', [
	'Menu:ConfigFileEditor' => 'Plain text editor~~',
	'config-edit-title' => 'Konfigurations-Editor',
	'config-edit-intro' => 'Achtung: Eine falsche Konfiguration kann dazu führen, dass '.ITOP_APPLICATION_SHORT.' für alle Benutzer unbenutzbar ist!',
	'Menu:ConfigEditor' => 'Konfiguration',
	'config-apply' => 'Anwenden (Ctrl+S)',
	'config-apply-title' => 'Anwenden (Ctrl+S)',
	'config-cancel' => 'Zurücksetzen',
	'config-saved' => 'Erfolgreich gespeichert',
	'config-confirm-cancel' => 'Ihre Änderungen werden nicht gespeichert.',
	'config-no-change' => 'Keine Änderungen: Die Datei wurde nicht verändert.',
	'config-reverted' => 'Die Konfiguration wurde zurückgesetzt',
	'config-parse-error' => 'Zeile %2$d: %1$s.<br/>Die Datei wurde nicht aktualisiert.',
	'config-current-line' => 'Editiere Zeile: %1$s',
	'config-saved-warning-db-password' => 'Die Konfiguration wurde gespeichert. Das Backup wird NICHT funktionieren, im Datenbankpasswort sind unzulässige Zeichen enthalten.',
	'config-error-transaction' => 'Fehler: Ungültige Transaction ID. Die Konfiguration wurde <b>NICHT</b> modifiziert.',
	'config-error-file-changed' => 'Fehler: Die Konfigurationsdatei hat sich seit dem Öffnen geändert und kann nicht gespeichert werden. Aktualisieren Sie die Datei und wenden Sie Ihre Änderungen erneut an.',
	'config-not-allowed-in-demo' => 'Entschuldigung, '.ITOP_APPLICATION_SHORT.' befindet sich im <b>Demo-Modus</b>: Die Konfigurationsdatei kann nicht bearbeitet werden.',
	'config-interactive-not-allowed' => 'Die interaktive Bearbeitung der '.ITOP_APPLICATION_SHORT.' Konfiguration wurde deaktiviert. Siehe <code>\'config_editor\' => \'disabled\'</code> in der Konfigurationsdatei.',
	'config-sensitive-declassified-in-store' => 'Some parameters that are not sensitive are present in the sensitive configuration file and should be moved to the general configuration.~~',
	'config-sensitive-added-missing-from-store' => 'Some parameters declared as sensitive are not set in the sensitive configuration file, so their default value is used and they should be set there.~~',
	'config-sensitive-managed-by-sysadmin-title' => 'Sensitive parameters~~',
	'config-sensitive-separate-file' => 'Sensitive parameters are managed by the system administrator in a separate file and cannot be set in this editor.~~',
	'config-sensitive-label' => 'Sensitive parameters~~',
	'config-sensitive-learn-more' => 'Read the documentation~~',
	'config-sensitive-description:db_host' => 'Host name or address of the database server~~',
	'config-sensitive-description:db_name' => 'Name of the database~~',
	'config-sensitive-description:db_user' => 'User account used to connect to the database~~',
	'config-sensitive-description:db_pwd' => 'Password of the user account used to connect to the database~~',
	'config-sensitive-description:db_subname' => 'Prefix of the names of the tables in the database~~',
	'config-sensitive-description:encryption_key' => 'Key used to encrypt the sensitive data stored in the database~~',
	'config-sensitive-description:allowed_login_types' => 'Authentication methods allowed to log in, separated by |~~',
	'config-sensitive-excluded' => 'excluded~~',
	'config-sensitive-added' => 'added~~',
	'config-sensitive-excluded-tooltip' => 'Excluded by system administrator~~',
	'config-sensitive-added-tooltip' => 'Added by system administrator~~',
	'config-sensitive-managed-by-sysadmin' => 'Sensitive parameters are now managed by the system administrator and no longer available in the configuration editor.<br>See the documentation to learn more about sensitive configuration and the best practices for tailoring the list of sensitive parameters to your needs.~~',
	'config-sensitive-line-shadowed' => 'This sensitive parameter should be managed by the system administrator. It is still read from this file: ask the system administrator to move it to the sensitive configuration file.~~',
	'config-sensitive-line-declassified' => 'This parameter is not sensitive but is also present in the sensitive configuration file, where it is ignored. Inform the system administrator so that they can move it to the general configuration.~~',
	'config-sensitive-keys-concerned' => 'Parameters: %1$s~~',
	'config-sensitive-inform-admin' => 'Inform the system administrator so that they can perform the switch.~~',
	'config-sensitive-list-title' => 'List of sensitive parameters~~',
	'config-sensitive-section-core' => 'Core parameters~~',
	'config-sensitive-line-refused' => 'Sensitive parameters cannot be set in this editor: remove this line.~~',
]);
