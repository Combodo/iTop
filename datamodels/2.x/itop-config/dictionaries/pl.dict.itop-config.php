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
Dict::Add('PL PL', 'Polish', 'Polski', [
	'Menu:ConfigFileEditor' => 'Plain text editor~~',
	'config-edit-title' => 'Edycja pliku konfiguracyjnego',
	'config-edit-intro' => 'Zachowaj ostrożność podczas edycji pliku konfiguracyjnego.',
	'Menu:ConfigEditor' => 'Konfiguracja ogólna',
	'config-apply' => 'Zastosuj',
	'config-apply-title' => 'Zastosuj (Ctrl+S)',
	'config-cancel' => 'Reset',
	'config-saved' => 'Zapisano pomyślnie.',
	'config-confirm-cancel' => 'Twoje zmiany zostaną utracone.',
	'config-no-change' => 'Brak zmian: plik pozostał niezmieniony.',
	'config-reverted' => 'Konfiguracja została przywrócona.',
	'config-parse-error' => 'Linia %2$d: %1$s.<br/>Plik NIE został zaktualizowany.',
	'config-current-line' => 'Edycja linii: %1$s',
	'config-saved-warning-db-password' => 'Zapisano pomyślnie, ale kopia zapasowa nie działa z powodu nieobsługiwanych znaków w haśle bazy danych.',
	'config-error-transaction' => 'Błąd: nieprawidłowy identyfikator transakcji. Konfiguracja <b>NIE</b> została zmodyfikowana.',
	'config-error-file-changed' => 'Błąd: Plik konfiguracyjny został zmieniony od czasu jego otwarcia i nie można go zapisać. Odśwież i ponownie zastosuj zmiany.',
	'config-not-allowed-in-demo' => 'Sorry, '.ITOP_APPLICATION_SHORT.' jest w <b>trybie demonstracyjnym</b>: nie można edytować pliku konfiguracyjnego.',
	'config-interactive-not-allowed' => ITOP_APPLICATION_SHORT.' interaktywna edycja konfiguracji została wyłączona. Zobacz <code>\'config_editor\' => \'disabled\'</code> w pliku konfiguracyjnym.',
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
