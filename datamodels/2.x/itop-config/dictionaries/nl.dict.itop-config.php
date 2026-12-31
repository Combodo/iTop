<?php

/**
 * Localized data
 *
 * @copyright Copyright (C) 2010-2024 Combodo SAS
 * @license    https://opensource.org/licenses/AGPL-3.0
 *
 */
/**
 * @author Jeffrey Bostoen <info@jeffreybostoen.be> (2018 - 2022)
 * @author Thomas Casteleyn <thomas.casteleyn@super-visions.com>
 */
Dict::Add('NL NL', 'Dutch', 'Nederlands', [
	'Menu:ConfigFileEditor' => 'Plain text editor~~',
	'config-edit-title' => 'Aanpassen configuratie',
	'config-edit-intro' => 'Wees uiterst voorzichtig bij het aanpassen van de configuratie.',
	'Menu:ConfigEditor' => 'Configuratie',
	'config-apply' => 'Opslaan',
	'config-apply-title' => 'Opslaan (Ctrl+S)',
	'config-cancel' => 'Herbegin',
	'config-saved' => 'Wijzigingen zijn opgeslagen.',
	'config-confirm-cancel' => 'Je wijzigingen zullen verloren gaan.',
	'config-no-change' => 'Er zijn geen wijzigingen vastgesteld.',
	'config-reverted' => 'De wijzigingen zijn ongedaan gemaakt.',
	'config-parse-error' => 'Regel %2$d: %1$s.<br/>Het bestand werd <b>NIET</b> opgeslagen.',
	'config-current-line' => 'Huidige regel: %1$s',
	'config-saved-warning-db-password' => 'Wijzigingen zijn opgeslagen, maar de backup zal niet werken doordat het databasewachtwoord karakters bevat die niet ondersteund zijn.',
	'config-error-transaction' => 'Fout: ongeldige Transactie ID. De configuratie is <b>NIET</b> aangepast.',
	'config-error-file-changed' => 'Fout: Het configuratiebestand is gewijzigd sinds je het geopend hebt en kan niet opgeslagen worden. Herlaad en pas je wijzigingen opnieuw toe.',
	'config-not-allowed-in-demo' => 'Sorry, '.ITOP_APPLICATION_SHORT.' is in <b>demo mode</b>: Het configuratiebestand kan niet aangepast worden.',
	'config-interactive-not-allowed' => 'Interactieve aanpassing van de '.ITOP_APPLICATION_SHORT.' configuratie is uitgeschackeld. Zie <code>\'config_editor\' => \'disabled\'</code> in het configuratiebestand.',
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
