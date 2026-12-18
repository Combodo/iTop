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
Dict::Add('PT BR', 'Brazilian', 'Brazilian', [
	'Menu:ConfigFileEditor' => 'Plain text editor~~',
	'config-edit-title' => 'Editor do arquivo de configuração',
	'config-edit-intro' => 'Tenha cuidado ao editar o arquivo de configuração',
	'Menu:ConfigEditor' => 'Configurações',
	'config-apply' => 'Aplicar',
	'config-apply-title' => 'Aplicar (Ctrl+S)',
	'config-cancel' => 'Descartar alterações',
	'config-saved' => 'Gravado com sucesso',
	'config-confirm-cancel' => 'Suas alterações serão perdidas',
	'config-no-change' => 'Sem alteração: nenhuma alteração realizada no arquivo',
	'config-reverted' => 'A configuração foi restaurada',
	'config-parse-error' => 'Linha %2$d: %1$s.<br/>O arquivo não foi atualizado',
	'config-current-line' => 'Editando linha: %1$s',
	'config-saved-warning-db-password' => 'Salvo com sucesso, mas o backup não vai funcionar devido aos caracteres não suportados na senha do banco de dados',
	'config-error-transaction' => 'Error: invalid Transaction ID. The configuration was <b>NOT</b> modified.~~',
	'config-error-file-changed' => 'Error: The Configuration file has changed since you opened it and cannot be saved. Refresh and apply your changes again.~~',
	'config-not-allowed-in-demo' => 'Sorry, '.ITOP_APPLICATION_SHORT.' is in <b>demonstration mode</b>: the configuration file cannot be edited.~~',
	'config-interactive-not-allowed' => ITOP_APPLICATION_SHORT.' interactive edition of the configuration as been disabled. See <code>\'config_editor\' => \'disabled\'</code> in the configuration file.~~',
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
