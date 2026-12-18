<?php

/**
 * Localized data
 *
 * @copyright Copyright (C) 2010-2024 Combodo SAS
 * @license    https://opensource.org/licenses/AGPL-3.0
 *
 */
/**
 *
 */
Dict::Add('IT IT', 'Italian', 'Italiano', [
	'Menu:ConfigFileEditor' => 'Plain text editor~~',
	'config-edit-title' => 'Editor del File di Configurazione',
	'config-edit-intro' => 'Prestare molta attenzione durante la modifica del file di configurazione.',
	'Menu:ConfigEditor' => 'Configurazione',
	'config-apply' => 'Applica',
	'config-apply-title' => 'Applica (Ctrl+S)',
	'config-cancel' => 'Reset',
	'config-saved' => 'Salvato con successo.',
	'config-confirm-cancel' => 'Le tue modifiche andranno perse.',
	'config-no-change' => 'Nessun cambiamento: il file è rimasto invariato.',
	'config-reverted' => 'La configurazione è stata ripristinata.',
	'config-parse-error' => 'Linea %2$d: %1$s.<br/>Il file NON è stato aggiornato.',
	'config-current-line' => 'Modifica linea: %1$s',
	'config-saved-warning-db-password' => 'Salvato con successo, ma il backup non funzionerà a causa di caratteri non supportati nella password del database.',
	'config-error-transaction' => 'Errore: ID di Transazione non valido. La configurazione <b>NON</b> è stata modificata.',
	'config-error-file-changed' => 'Errore: Il file di Configurazione è stato modificato da quando lo hai aperto e non può essere salvato. Aggiorna e applica nuovamente le tue modifiche.',
	'config-not-allowed-in-demo' => 'Spiacente, '.ITOP_APPLICATION_SHORT.' è in <b>modalità dimostrativa</b>: il file di configurazione non può essere modificato.',
	'config-interactive-not-allowed' => 'La modifica interattiva della configurazione di '.ITOP_APPLICATION_SHORT.' è stata disabilitata. Vedere <code>\'config_editor\' => \'disabled\'</code> nel file di configurazione.',
	'config-sensitive-declassified-in-store' => 'The following parameters were declassified in sensitive.parameters.env.local but are still present in sensitive-config-itop.yml and ignored there: %1$s. Ask the system administrator to reconcile the configuration files with <code>php setup/validate-sensitive-config.php --fix --env=%2$s</code>. Saving this editor will not reconcile the YAML file.~~',
	'config-sensitive-managed-by-sysadmin-title' => 'Sensitive parameters management~~',
	'config-sensitive-separate-file' => 'Sensitive parameters are managed by the system administrator in a separate file and cannot be set in this editor.~~',
	'config-sensitive-label' => 'Sensitive parameters~~',
	'config-sensitive-notify-button' => 'Notify the system administrator~~',
	'config-sensitive-notify-sent' => 'The system administrator has been notified by email.~~',
	'config-sensitive-notify-no-recipient' => 'No email address of the system administrator is recorded (ITOP_SENSITIVE_ADMIN_EMAIL in sensitive.parameters.env.local, or asked by the setup).~~',
	'config-sensitive-notify-failed' => 'The email could not be sent to the system administrator.~~',
	'config-sensitive-notify-nothing' => 'There is nothing to report anymore, reload the page.~~',
	'config-sensitive-managed-by-sysadmin' => 'Some parameters are now under the responsibility of the system administrator: they are stored in a dedicated file and can no longer be viewed or modified from the interface. Parameters concerned:~~',
]);
