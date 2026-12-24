<?php

/**
 * Copyright (C) 2013-2024 Combodo SAS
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
 *
 *
 */

define('ITOP_APPLICATION', 'iTop');
define('ITOP_APPLICATION_SHORT', 'iTop');

/**
 * Constant containing the application version
 * Warning: this might be different from iTop core version!
 *
 * @see ITOP_CORE_VERSION to get iTop core version
 */
define('ITOP_VERSION', '3.2.3-dev');

define('ITOP_VERSION_NAME', 'Fullmoon');
define('ITOP_REVISION', 'svn');
define('ITOP_BUILD_DATE', '$WCNOW$');
define('ITOP_VERSION_FULL', ITOP_VERSION.'-'.ITOP_REVISION);

define('ACCESS_USER_WRITE', 1);
define('ACCESS_ADMIN_WRITE', 2);
define('ACCESS_FULL', ACCESS_USER_WRITE | ACCESS_ADMIN_WRITE);
define('ACCESS_READONLY', 0);

/**
 * Configuration read/write
 *
 * @copyright   Copyright (C) 2010-2024 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

require_once('attributedef.class.inc.php'); // For the defines
require_once('simplecrypt.class.inc.php');

use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;
use Combodo\iTop\Core\Config\Sensitive\SensitiveId;
use Combodo\iTop\Core\Config\Sensitive\SensitiveParameters;

// was utf8 but it only supports BMP chars (https://dev.mysql.com/doc/refman/5.5/en/charset-unicode-utf8mb4.html)
// so we switched to utf8mb4 in iTop 2.5, adding dependency to MySQL 5.5.3
// The config params db_character_set and db_collation were introduced as a temporary workaround and removed in iTop 2.5
// now everything uses those fixed value !
define('DEFAULT_CHARACTER_SET', 'utf8mb4');
define('DEFAULT_COLLATION', 'utf8mb4_unicode_ci');

define('DEFAULT_LOG_GLOBAL', true);
define('DEFAULT_LOG_NOTIFICATION', true);
define('DEFAULT_LOG_ISSUE', true);
define('DEFAULT_LOG_WEB_SERVICE', true);

define('DEFAULT_QUERY_CACHE_ENABLED', true);

define('DEFAULT_MIN_DISPLAY_LIMIT', 20);
define('DEFAULT_MAX_DISPLAY_LIMIT', 30);
define('DEFAULT_STANDARD_RELOAD_INTERVAL', 5 * 60);
define('DEFAULT_FAST_RELOAD_INTERVAL', 1 * 60);
define('DEFAULT_SECURE_CONNECTION_REQUIRED', false);
define('DEFAULT_ALLOWED_LOGIN_TYPES', 'form|external|basic|token');
define('DEFAULT_EXT_AUTH_VARIABLE', '$_SERVER[\'REMOTE_USER\']');
define('DEFAULT_ENCRYPTION_KEY', '@iT0pEncr1pti0n!'); // We'll use a random generated key later (if possible)
define('DEFAULT_ENCRYPTION_LIB', 'Mcrypt'); // We'll define the best encryption available later
define('DEFAULT_HASH_ALGO', PASSWORD_DEFAULT);

/**
 * Config
 * configuration data (this class cannot not be localized, because it is responsible for loading the dictionaries)
 *
 * @see \MetaModel::GetConfig() to get the config, if the metamodel was already loaded
 * @see utils::GetConfig() to load config from the current env, if metamodel is not loaded
 * @package     iTopORM
 */
class Config
{
	//protected $m_bIsLoaded = false;
	protected $m_sFile = '';

	protected $m_aAppModules;
	protected $m_aDataModels;
	protected $m_aWebServiceCategories;
	protected $m_aAddons;

	/** @var ConfigPlaceholdersResolver */
	private $oConfigPlaceholdersResolver;

	protected $m_aModuleSettings;
	/**
	 * @var \iTopConfigParser|null
	 */
	private $oItopConfigParser;
	//for each conf entry, whether the non interpreted value can be kept in case is is written back to the disk.
	private $m_aCanOverrideSettings;

	/** @var \Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore|null store bound to this config (N°10293) */
	private ?SensitiveConfigStore $oSensitiveStore = null;
	/** @var bool whether the bound store exists (opt-in) */
	private bool $bSensitiveStoreExists = false;
	private ?SensitiveParameters $oSensitiveParameters = null;
	/** @var bool write guard on sensitive keys (disabled while loading the file) */
	private bool $bSensitiveGuardEnabled = false;
	/** @var string[] sensitive keys found in the config file (ignored when the sensitive store has them) */
	private array $aShadowedSensitiveKeys = [];
	/** @var array<string, mixed> values of the sensitive keys found in the config file, only used to write them back on request */
	private array $aShadowedSensitiveValues = [];
	/** @var string[] sensitive keys of the config file that {@see RenderFileContent()} must keep in the config file */
	private array $aPreservedSensitiveKeys = [];
	/** @var string[]|null sensitive settings declared by the installed modules, null when this instance has not discovered the modules */
	private ?array $aModuleSensitiveKeys = null;
	/** @var array<string, bool> "<module>.<setting>" absent from the config file, only defined by sensitive keys of the sensitive store (N°10293) */
	private array $aModuleSettingsOnlyInStore = [];

	/**
	 * New way to store the settings !
	 *
	 * @var array
	 * @since 2.5.0 db* variables
	 * @since 2.7.0 export_pdf_font param
	 */
	protected $m_aSettings = [
		'log_level_min'                      => [
			'type'                => 'array',
			'description'         => 'Optional min log level, per channel.',
			'default'             => '',
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'log_level_min.write_in_db'          => [
			'type'                => 'array',
			'description'         => 'Optional min log level IN DB, per channel.',
			'default'             => '',
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'log_purge.enabled'       => [
			'type'                => 'bool',
			'description'         => 'Optional purge activation.',
			'default'             => false,
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'log_purge.max_keep_days'                       => [
			'type'                => 'integer',
			'description'         => 'Optional purge number of days to keep logs.',
			'default'             => 365,
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'event_service.debug.filter_events'             => [
			'type'                => 'array',
			'description'         => 'List of events name to filter Event Service debug messages',
			'default'             => [],
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'event_service.debug.filter_sources'            => [
			'type'                => 'array',
			'description'         => 'List of event sources to filter Event Service debug messages',
			'default'             => '',
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'temporary_object.force_creation'    => [
			'type'                => 'bool',
			'description'         => 'If true, all the objects created by the external key are temporary',
			'default'             => false,
			'value'               => false,
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'temporary_object.lifetime'          => [
			'type'                => 'integer',
			'description'         => 'Seconds for temporary objects created',
			'default'             => 300,
			'value'               => 300,
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'temporary_object.watchdog_interval' => [
			'type'                => 'integer',
			'description'         => 'Seconds between watchdog signals',
			'default'             => 60,
			'value'               => false,
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'temporary_object.garbage_interval'  => [
			'type'                => 'integer',
			'description'         => 'Seconds between garbage collections',
			'default'             => 60,
			'value'               => false,
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'app_env_label'                      => [
			'type'                => 'string',
			'description'         => 'Label displayed to describe the current application environment, defaults to the environment name (e.g. "production")',
			'default'             => '',
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'app_root_url'                       => [
			'type'                => 'string',
			'description'         => 'Root URL used for navigating within the application, or from an email to the application (you can put $SERVER_NAME$ as a placeholder for the server\'s name)',
			'default'             => '',
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => true,
		],
		'app_icon_url'                       => [
			'type'                => 'string',
			'description'         => 'Hyperlink to redirect the user when clicking on the application icon (in the main window, or login/logoff pages)',
			'default'             => 'http://www.combodo.com/itop',
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'db_host'                                       => [
			'type'                => 'string',
			'sensitive' => true,
			'default'             => null,
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => true,
		],
		'db_user'                            => [
			'type' => 'string',
			'sensitive' => true,
			'default' => null,
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'db_pwd' => [
			'type' => 'string',
			'sensitive' => true,
			'default' => null,
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'db_name' => [
			'type' => 'string',
			'sensitive' => true,
			'default' => null,
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'db_subname' => [
			'type' => 'string',
			'sensitive' => true,
			'default' => null,
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'db_tls.enabled' => [
			'type' => 'bool',
			'description' => 'If true then the connection to the DB will be encrypted',
			'sensitive' => true,
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'db_tls.ca' => [
			'type' => 'string',
			'description' => 'Path to certificate authority file for SSL',
			'sensitive' => true,
			'default' => '',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'db_core_transactions_enabled' => [
			'type' => 'bool',
			'description' => 'If true, CRUD transactions in iTop core will be enabled',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'db_core_transactions_retry_count' => [
			'type' => 'integer',
			'description' => 'Number of times the current transaction is tried',
			'default' => 3,
			'value' => 3,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'db_core_transactions_retry_delay_ms' => [
			'type' => 'integer',
			'description' => 'Base delay in milliseconds between transaction tries',
			'default' => 500,
			'value' => 500,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'skip_check_to_write' => [
			'type' => 'bool',
			'description' => 'Disable data format and integrity checks to boost up data load (insert or update)',
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'skip_check_ext_keys' => [
			'type' => 'bool',
			'description' => 'Disable external key check when checking the value of attributes',
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		// Deprecated in 3.0.0  N°2591 Will be removed in 3.1
		'skip_strong_security' => [
			'type' => 'bool',
			'description' => 'Disable strong security - TEMPORARY: this flag should be removed when we are more confident in the recent change in security',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'query_optimization_enabled' => [
			'type' => 'bool',
			'description' => 'The queries are optimized based on the assumption that the DB integrity has been preserved. By disabling the optimization one can ensure that the fetched data is clean... but this can be really slower or not usable at all (some queries will exceed the allowed number of joins in MySQL: 61!)',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'query_indentation_enabled' => [
			'type' => 'bool',
			'description' => 'For developers: format the SQL queries for human analysis',
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'disable_mandatory_ext_keys' => [
			'type' => 'bool',
			'description' => 'For developers: allow every external keys to be undefined',
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'graphviz_path' => [
			'type' => 'string',
			'description' => 'Path to the Graphviz "dot" executable for graphing objects lifecycle',
			'default' => '/usr/bin/dot',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'php_path' => [
			'type' => 'string',
			'description' => 'Path to the php executable in CLI mode',
			'default' => 'php',
			'value' => 'php',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
			'sensitive' => true,
		],
		'session_name' => [
			'type' => 'string',
			'description' => 'The name of the cookie used to store the PHP session id',
			'default' => 'iTop',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'max_combo_length' => [
			'type' => 'integer',
			'description' => 'The maximum number of elements in a drop-down list. If more then an autocomplete will be used',
			'default' => 50,
			'value' => 50,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'min_autocomplete_chars' => [
			'type' => 'integer',
			'description' => 'The minimum number of characters to type in order to trigger the "autocomplete" behavior',
			'default' => 2,
			'value' => 2,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'max_autocomplete_results' => [
			'type' => 'integer',
			'description' => 'The maximum number of result elements to display, no matter the total number of results',
			'default' => 150,
			'value' => 150,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'allow_menu_on_linkset' => [
			'type'                => 'bool',
			'description'         => 'Display Action menus in view mode on any LinkedSet with edit_mode != none',
			'default'             => true,
			'value'               => true,
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'allow_target_creation' => [
			'type' => 'bool',
			'description' => 'Displays the + button on external keys to create target objects',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		// Levels that trigger a confirmation in the CSV import/synchro wizard
		'csv_import_min_object_confirmation' => [
			'type' => 'integer',
			'description' => 'Minimum number of objects to check for the confirmation percentages',
			'default' => 3,
			'value' => 3,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'csv_import_errors_percentage' => [
			'type' => 'integer',
			'description' => 'Percentage of errors that trigger a confirmation in the CSV import',
			'default' => 50,
			'value' => 50,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'csv_import_modifications_percentage' => [
			'type' => 'integer',
			'description' => 'Percentage of modifications that trigger a confirmation in the CSV import',
			'default' => 50,
			'value' => 50,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'csv_import_creations_percentage' => [
			'type' => 'integer',
			'description' => 'Percentage of creations that trigger a confirmation in the CSV import',
			'default' => 50,
			'value' => 50,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'csv_import_history_display' => [
			'type' => 'bool',
			'description' => 'Display the history tab in the import wizard',
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'export_pdf_font' => [ // @since 2.7.0 PR #49 / N°1947
							   'type'                => 'string',
							   'description'         => 'Font used when generating a PDF file',
							   'default'             => 'DejaVuSans', // DejaVuSans is a UTF-8 Unicode font, embedded in the TCPPDF lib we're using
							   // Standard PDF fonts like helvetica or times newroman are NOT Unicode
							   // A new DroidSansFallback can be used to improve CJK support (se PR #49)
							   'value'               => '',
							   'source_of_value'     => '',
							   'show_in_conf_sample' => false,
		],
		'access_mode' => [
			'type' => 'integer',
			'description' => 'Access mode: ACCESS_READONLY = 0, ACCESS_ADMIN_WRITE = 2, ACCESS_FULL = 3',
			'default' => ACCESS_FULL,
			'value' => ACCESS_FULL,
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'access_message' => [
			'type' => 'string',
			'description' => 'Message displayed to the users when there is any access restriction',
			'default' => 'iTop is temporarily frozen, please wait... (the admin team)',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'online_help' => [
			'type' => 'string',
			'description' => 'Hyperlink to the online-help web page',
			'default' => 'http://www.combodo.com/itop-help',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'log_usage' => [
			'type' => 'bool',
			'description' => 'Log the usage of the application (i.e. the date/time and the user name of each login)',
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'log_filename_builder_impl'             => [
			'type' => 'string',
			'description' => 'Name of the iLogFileNameBuilder to use',
			'default' => 'MonthlyRotatingLogFileNameBuilder',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'log_rest_service'                      => [
			'type'                => 'bool',
			'description'         => 'Log the usage of the REST/JSON service',
			'default'             => false,
			'value'               => false,
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'synchro_trace'                         => [
			'type'                => 'string',
			'description'         => 'Synchronization details: none, display, save (includes \'display\')',
			'default'             => 'none',
			'value'               => 'none',
			'source_of_value'     => '',
			'show_in_conf_sample' => true,
		],
		'synchro_obsolete_replica_locks_object' => [
			'type'                => 'bool',
			'description'         => 'Obsolete synchro replicas prevent object modification by any mean (eg. anonymization)',
			'default'             => true,
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => true,
		],
		'link_set_item_separator'               => [
			'type'                => 'string',
			'description'         => 'Link set from string: line separator',
			'default'             => '|',
			'value'               => '|',
			'source_of_value'     => '',
			'show_in_conf_sample' => true,
		],
		'link_set_attribute_separator'          => [
			'type'                => 'string',
			'description' => 'Link set from string: attribute separator',
			'default' => ';',
			'value' => ';',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'link_set_value_separator'              => [
			'type' => 'string',
			'description' => 'Link set from string: value separator (between the attcode and the value itself',
			'default' => ':',
			'value' => ':',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'link_set_attribute_qualifier' => [
			'type' => 'string',
			'description' => 'Link set from string: attribute qualifier (encloses both the attcode and the value)',
			'default' => "'",
			'value' => "'",
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'link_set_max_edit_ext_key' => [
			'type'                => 'integer',
			'description'         => 'Maximum number of items in the link that allow editing the remote external key. Above that limit, remote external key cannot be edited. Mind that setting this limit too high can have a negative impact on performances.',
			'default'             => 50,
			'value'               => 50,
			'source_of_value'     => '',
			'show_in_conf_sample' => true,
		],
		'list.highlight_abstract_class' => [
			'type'                => 'bool',
			'description'         => 'Compute highlight row colors for lists of abstract objects. Mind that setting this to true has a negative impact on performances.',
			'default'             => false,
			'value'               => false,
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'tag_set_item_separator' => [
			'type' => 'string',
			'description' => 'Tag set from string: tag label separator',
			'default' => '|',
			'value' => '|',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'cron_max_execution_time' => [
			'type'                => 'integer',
			'description'         => 'Duration (seconds) of the cron.php script : if exceeded the script will exit even if there are remaining tasks to process. Must be shorter than php max_execution_time setting (note than when using CLI, this is set to 0 by default which means unlimited). If cron.php is ran via web, it must be shorter than the web server response timeout.',
			'default'             => 600,
			'value'               => 600,
			'source_of_value'     => '',
			'show_in_conf_sample' => true,
		],
		'cron_task_max_execution_time' => [
			'type' => 'integer',
			'description' => 'Background tasks will use this value (integer) multiplicated by its periodicity (in seconds) as max duration per cron execution. 0 is unlimited time',
			'default' => 0,
			'value' => 0,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'cron_sleep' => [
			'type' => 'integer',
			'description' => 'Duration (seconds) before cron.php checks again if something must be done',
			'default' => 2,
			'value' => 2,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'async_task_retries' => [
			'type' => 'array',
			'description' => 'Automatic retries of asynchronous tasks in case of failure (per class)',
			'default' => ['AsyncSendEmail' => ['max_retries' => 0, 'retry_delay' => 600]],
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'email_asynchronous' => [
			'type' => 'bool',
			'description' => 'If set, the emails are sent off line, which requires cron.php to be activated. Exception: some features like the email test utility will force the serialized mode',
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'email_transport' => [
			'type' => 'string',
			'description' => 'Mean to send emails: PHPMail (uses the function mail()), SMTP (implements the client protocol) or SMTP_OAuth (connect to the server using OAuth 2.0)',
			'default' => "PHPMail",
			'value' => "PHPMail",
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'email_transport_smtp.host' => [
			'type' => 'string',
			'description' => 'host name or IP address (optional)',
			'default' => "localhost",
			'value' => "localhost",
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'email_transport_smtp.port' => [
			'type' => 'integer',
			'description' => 'port number (optional)',
			'default' => 25,
			'value' => 25,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'email_transport_smtp.encryption'          => [
			'type' => 'string',
			'description' => 'tls or ssl (optional)',
			'default' => "",
			'value' => "",
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'email_transport_smtp.username'            => [
			'type'                => 'string',
			'description'         => 'Authentication user (optional)',
			'default'             => "",
			'value'               => "",
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'email_transport_smtp.password'            => [
			'type'                => 'string',
			'description'         => 'Authentication password (optional)',
			'sensitive'           => true,
			'default'             => "",
			'value'               => "",
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'email_transport_smtp.allow_self_signed' => [
			'type'                => 'bool',
			'description'         => 'Allow self signed peer certificates',
			'default'             => false,
			'value'               => false,
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
			'sensitive'           => true,
		],
		'email_transport_smtp.verify_peer' => [
			'type'                => 'bool',
			'description'         => 'Verify peer certificate',
			'default'             => true,
			'value'               => true,
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
			'sensitive'           => true,
		],
		'email_css' => [
			'type' => 'string',
			'description' => 'CSS that will override the standard stylesheet used for the notifications',
			'default' => "",
			'value' => "",
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'email_default_sender_address' => [
			'type' => 'string',
			'description' => 'Default address provided in the email from header field.',
			'default' => "",
			'value' => "",
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'email_default_sender_label' => [
			'type' => 'string',
			'description' => 'Default label provided in the email from header field.',
			'default' => "",
			'value' => "",
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'apc_cache.enabled' => [
			'type' => 'bool',
			'description' => 'If set, the APC cache is allowed (the PHP extension must also be active)',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => true,
			'sensitive' => true,
		],
		'apc_cache.query_ttl' => [
			'type' => 'integer',
			'description' => 'Time to live set in APC for the prepared queries (seconds - 0 means no timeout)',
			'default' => 3600,
			'value' => 3600,
			'source_of_value' => '',
			'show_in_conf_sample' => true,
			'sensitive' => true,
		],
		'apc_cache_emulation.max_entries' => [
			'type' => 'integer',
			'description' => 'Maximum number of cache entries (0 means no limit)',
			'default' => 1000,
			'value' => 1000,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
			'sensitive' => true,
		],
		/**
		 * The timezone is automatically set using this parameter in \utils::InitTimeZone
		 * This method is called almost everywhere, cause it's called in \MetaModel::LoadConfig and exec.php... but you might
		 * need to get it yourself !
		 *
		 * @used-by utils::InitTimeZone()
		 */
		'timezone' => [
			'type' => 'string',
			'description' => 'Timezone (reference: http://php.net/manual/en/timezones.php). If empty, it will be left unchanged and MUST be explicitly configured in PHP',
			// examples... not used (nor 'description')
			'examples' => [
				'America/Sao_Paulo',
				'America/New_York (standing for EDT)',
				'America/Los_Angeles (standing for PDT)',
				'Asia/Istanbul',
				'Asia/Singapore',
				'Africa/Casablanca',
				'Australia/Sydney',
			],
			'default' => 'Europe/Paris',
			'value' => 'Europe/Paris',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'cas_include_path' => [
			'type' => 'string',
			'description' => 'Deprecated, the lib is now included with iTop',
			// examples... not used (nor 'description')
			'default' => '',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'cas_version' => [
			'type' => 'string',
			'description' => 'The CAS protocol version to use: "1.0" (CAS v1), "2.0" (CAS v2) or "S1" (SAML V1) )',
			// examples... not used (nor 'description')
			'default' => '2.0',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'cas_host' => [
			'type' => 'string',
			'description' => 'The name of the CAS host',
			// examples... not used (nor 'description')
			'default' => '',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'cas_port' => [
			'type' => 'integer',
			'description' => 'The port used by the CAS server',
			// examples... not used (nor 'description')
			'default' => 443,
			'value' => 443,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'cas_context' => [
			'type' => 'string',
			'description' => 'The CAS context',
			// examples... not used (nor 'description')
			'default' => '',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'cas_server_ca_cert_path' => [
			'type' => 'string',
			'description' => 'The path where to find the certificate of the CA for validating the certificate of the CAS server',
			// examples... not used (nor 'description')
			'default' => '',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'cas_logout_redirect_service' => [
			'type' => 'string',
			'description' => 'The redirect service (URL) to use when logging-out with CAS',
			// examples... not used (nor 'description')
			'default' => '',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'cas_memberof' => [
			'type' => 'string',
			'description' => 'A semicolon separated list of group names that the user must be member of (works only with SAML - e.g. cas_version=> "S1")',
			// examples... not used (nor 'description')
			'default' => '',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'cas_user_synchro' => [
			'type' => 'bool',
			'description' => 'Whether or not to synchronize users with CAS/LDAP',
			// examples... not used (nor 'description')
			'default' => 0,
			'value' => 0,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'cas_update_profiles' => [
			'type' => 'bool',
			'description' => 'Whether or not to update the profiles of an existing user from the CAS information',
			// examples... not used (nor 'description')
			'default' => 0,
			'value' => 0,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'cas_profile_pattern' => [
			'type' => 'string',
			'description' => 'A regular expression pattern to extract the name of the iTop profile from the name of an LDAP/CAS group',
			// examples... not used (nor 'description')
			'default' => '/^cn=([^,]+),/',
			'value' => '/^cn=([^,]+),/',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'cas_default_profiles' => [
			'type' => 'string',
			'description' => 'A semi-colon separated list of iTop Profiles to use when creating a new user if no profile is retrieved from CAS',
			// examples... not used (nor 'description')
			'default' => 'Portal user',
			'value' => 'Portal user',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'cas_debug' => [
			'type' => 'bool',
			'description' => 'Activate the CAS debug',
			// examples... not used (nor 'description')
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'ext_auth_variable' => [
			'type' => 'string',
			'description' => 'External authentication expression (allowed: $_SERVER[\'key\'], $_COOKIE[\'key\'], $_REQUEST[\'key\'], getallheaders()[\'Header-Name\'])',
			'default' => '$_SERVER[\'REMOTE_USER\']',
			'value' => '$_SERVER[\'REMOTE_USER\']',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'login_debug' => [
			'type' => 'bool',
			'description' => 'Activate the login FSM debug',
			// examples... not used (nor 'description')
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'forgot_password' => [
			'type' => 'bool',
			'description' => 'Enable the "Forgot password" feature',
			// examples... not used (nor 'description')
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'forgot_password_from' => [
			'type' => 'string',
			'description' => 'Sender email address for the "forgot password" feature. If empty, defaults to the recipient\'s  email address.',
			// examples... not used (nor 'description')
			'default' => '',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'forgot_password.url' => [
			'type'                => 'string',
			'description'         => 'Set this value to your "forgot password" service URL if it should be handled out of '.ITOP_APPLICATION_SHORT.'. Note that it will apply to all users (iTop users, LDAP users, ...)',
			'default'             => '',
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'deadline_format' => [
			'type' => 'string',
			'description' => 'The format used for displaying "deadline" attributes: any string with the following placeholders: $date$, $difference$',
			// examples... $date$ ($deadline$)
			'default' => '$difference$',
			'value' => '$difference$',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'buttons_position' => [
			'type' => 'string',
			'description' => 'Deprecated since 3.0.0, buttons are now always on top of the form.',
			// examples... not used
			'default' => 'both',
			'value' => 'both',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'shortcut_actions' => [
			'type' => 'string',
			'description' => 'Actions that are available as direct buttons next to the "Actions" menu',
			// examples... not used
			'default' => 'UI:Menu:Modify,UI:Menu:New',
			'value' => 'UI:Menu:Modify',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'complex_actions_limit' => [
			'type' => 'integer',
			'description' => 'Display the "actions" menu items that require long computation only if the list of objects is contains less objects than this number (0 means no limit)',
			// examples... not used
			'default' => 50,
			'value' => 50,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'synchro_prevent_delete_all' => [
			'type' => 'bool',
			'description' => 'Stop the synchro if all the replicas of a data source become obsolete at the same time.',
			// examples... not used
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'source_dir' => [
			'type' => 'string',
			'description' => 'Source directory for the datamodel files. (which gets compiled to env-production).',
			// examples... not used
			'default' => '',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'csv_file_default_charset' => [
			'type' => 'string',
			'description' => 'Character set used by default for downloading and uploading data as a CSV file. Warning: it is case sensitive (uppercase is preferable).',
			// examples... not used
			'default' => 'ISO-8859-1',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'debug_report_spurious_chars' => [
			'type' => 'bool',
			'description' => 'Report, in the error log, the characters found in the output buffer, echoed by mistake in the loaded modules, and potentially corrupting the output',
			// examples... not used
			'default' => false,
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'impact_analysis_first_tab' => [
			'type' => 'string',
			'description' => 'Which tab to display first in the impact analysis view: list or graphics. Graphics are nicer but slower to display when there are many objects',
			// examples... not used
			'default' => 'graphics',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'impact_analysis_lazy_loading' => [
			'type'                => 'bool',
			'description'         => 'In the impact analysis view: display the analysis or filter before display',
			'default'             => false,
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'lifecycle.transitions_sort_type' => [
			'type'                => 'string',
			'description'         => 'How transitions will be sorted in the GUI. Possible values are "xml", "alphabetical", "fixed" or "relative"',
			'default'             => DBObject::DEFAULT_TRANSITIONS_SORT_TYPE,
			'value'               => DBObject::DEFAULT_TRANSITIONS_SORT_TYPE,
			'source_of_value'     => '',
			'show_in_conf_sample' => true,
		],
		'url_validation_pattern' => [
			'type'                => 'string',
			'description'         => 'Regular expression to validate/detect the format of an URL (URL attributes and Wiki formatting for Text attributes)',
			'default'             => AttributeURL::DEFAULT_VALIDATION_PATTERN,
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => true,
		],
		'email_validation_pattern' => [
			'type' => 'string',
			'description' => 'Regular expression to validate/detect the format of an eMail address',
			'default' => "[a-zA-Z0-9._&'-]+@[a-zA-Z0-9.-]+\.[a-zA-Z0-9-]{2,}",
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'email_decoration_class' => [
			'type' => 'string',
			'description' => 'CSS class(es) to use as decoration for the HTML rendering of the attribute. eg. "fas fa-envelope" will put a mail icon.',
			'default' => 'fas fa-envelope',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'phone_number_validation_pattern' => [
			'type' => 'string',
			'description' => 'Regular expression to validate/detect the format of a phone number',
			'default' => "[0-9.\-\ \+\(\)]+",
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'phone_number_url_pattern' => [
			'type' => 'string',
			'description' => 'Format for phone number url, use %1$s as a placeholder for the value. eg. "tel:%1$s" for regular phone applications or "callto:%1$s" for Skype. Default is "tel:%1$s".',
			'default' => 'tel:%1$s',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'phone_number_decoration_class' => [
			'type' => 'string',
			'description' => 'CSS class(es) to use as decoration for the HTML rendering of the attribute. eg. "fas fa-phone" will put a phone icon.',
			'default' => 'fas fa-phone',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'log_kpi_duration' => [
			'type' => 'integer',
			'description' => 'Level of logging for troubleshooting performance issues (1 to enable, 2 +blame callers) new: add "log_kpi_slow_queries" to limit the stats',
			// examples... not used
			'default' => 0,
			'value' => 0,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'log_kpi_slow_queries' => [
			'type' => 'float',
			'description' => 'Log only KPI duration stats lasting more than this value in seconds (0 for all)',
			'default' => 1,
			'value' => 1,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'log_kpi_memory' => [
			'type' => 'integer',
			'description' => 'Level of logging for troubleshooting memory limit issues',
			// examples... not used
			'default' => 0,
			'value' => 0,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'log_kpi_user_id' => [
			'type' => 'string',
			'description' => 'Limit the scope of users to the given user id (* means no limit)',
			// examples... not used
			'default' => '*',
			'value' => '*',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'log_kpi_generate_legacy_report' => [
			'type' => 'bool',
			'description' => 'Generate the legacy KPI report (kpi.html)',
			'default' => true,
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'max_linkset_output' => [
			'type' => 'integer',
			'description' => 'Maximum number of items shown when getting a list of related items in an email, using the form $this->some_list$. 0 means no limit.',
			'default' => 100,
			'value' => 100,
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'demo_mode' => [
			'type' => 'bool',
			'description' => 'Set to true to prevent users from changing passwords/languages',
			'default' => false,
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'portal_dispatch_urls' => [
			'type' => 'array',
			'description' => 'Associative array of sPortalId => Home page URL (relatively to the application root)',
			// examples... not used
			'default' => [],
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'max_execution_time_per_loop' => [
			'type' => 'integer',
			'description' => 'Maximum execution time requested, per loop, during bulk operations. Zero means no limit.',
			// examples... not used
			'default' => 30,
			'value' => 30,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'purge_data.max_chunk_size' => [
			'type' => 'integer',
			'description' => 'Maximum number of items deleted per loop. Used in function MetaModel::PurgeData',
			'default' => 1000,
			'value' => 1000,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'max_history_length' => [
			'type' => 'integer',
			'description' => 'Maximum length of the history table (in the "History" tab on each object) before it gets truncated. Latest modifications are displayed first.',
			// examples... not used
			'default' => 200,
			'value' => 200,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'full_text_chunk_duration' => [
			'type' => 'integer',
			'description' => 'Delay after which the results are displayed.',
			// examples... not used
			'default' => 2,
			'value' => 2,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'full_text_accelerators' => [
			'type' => 'array',
			'description' => 'Specifies classes to be searched at first (and the subset of data) when running the full text search.',
			'default' => [],
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'full_text_needle_min' => [
			'type' => 'integer',
			'description' => 'Minimum size of the full text needle.',
			'default' => 3,
			'value' => 3,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'tracking_level_linked_set_default' => [
			'type' => 'integer',
			'description' => 'Default tracking level if not explicitly set at the attribute level, for AttributeLinkedSet (defaults to NONE in case of a fresh install, LIST otherwise - this to preserve backward compatibility while upgrading from a version older than 2.0.3 - see TRAC #936)',
			'default' => LINKSET_TRACKING_LIST,
			'value' => LINKSET_TRACKING_LIST,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'tracking_level_linked_set_indirect_default' => [
			'type' => 'integer',
			'description' => 'Default tracking level if not explicitly set at the attribute level, for AttributeLinkedSetIndirect',
			'default' => LINKSET_TRACKING_ALL,
			'value' => LINKSET_TRACKING_ALL,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'user_rights_legacy' => [
			'type' => 'bool',
			'description' => 'Set to true to restore the buggy algorithm for the computation of user rights (within the same profile, ALLOW on the class itself has precedence on DENY of a parent class)',
			'default' => false,
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'xlsx_exporter_memory_limit' => [
			'type' => 'string',
			'description' => 'Memory limit to use when (interactively) exporting data to Excel',
			'default' => '2048M', // Huuuuuuge 2GB!
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'min_reload_interval' => [
			'type' => 'integer',
			'description' => 'Minimum refresh interval (seconds) for dashboards, shortcuts, etc. Even if the interval is set programmatically, it is forced to that minimum',
			'default' => 5, // In iTop 2.0.3, this was the hardcoded value
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'relations_max_depth' => [
			'type' => 'integer',
			'description' => 'Maximum number of successive levels (depth) to explore when displaying the impact/depends on relations.',
			'default' => 20, // In iTop 2.0.3, this was the hardcoded value
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'relations.complete_analysis' => [
			'type' => 'bool',
			'description' => 'Continue the impact/depends analysis even if a step is not visible to the user',
			'default' => false,
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'sessions_tracking.enabled' => [
			'type' => 'bool',
			'description' => 'Whether or not the whole mechanism to track active sessions is enabled. See PHP session.gc_maxlifetime setting to configure session expiration.',
			'default' => false,
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'sessions_tracking.session_handler_extension' => [
			'type' => 'string',
			'description' => 'to store more data in itop session files, set your own iSessionHandlerExtension implementation class in this variable',
			'default' => '',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'sessions_tracking.gc_threshold' => [
			'type' => 'integer',
			'description'         => 'fallback in case cron is not active: probability in percent that session files are cleanup during any itop request (100 means always)',
			'default'             => 1,
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'sessions_tracking.gc_duration_in_seconds' => [
			'type' => 'integer',
			'description' => 'fallback in case cron is not active: when a cleanup is triggered cleanup duration will not exceed this duration (in seconds).',
			'default' => 1,
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'transaction_storage' => [
			'type' => 'string',
			'description' => 'The type of mechanism to use for storing the unique identifiers for transactions (Session|File).',
			'default' => 'File',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'transactions_enabled' => [
			'type' => 'bool',
			'description' => 'Whether or not the whole mechanism to prevent multiple submissions of a page is enabled.',
			'default' => true,
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'transactions_gc_threshold' => [
			'type'                => 'integer',
			'description'         => 'probability in percent for the garbage collector to be triggered (100 mean always)',
			'default'             => 10, // added in itop 2.7.4, before the GC was always called
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'transactions_file_lifetime' => [
			'type'                => 'integer',
			'description'         => 'Value in seconds for the lifetime of a transaction file (after this duration, the transaction will be invalid and the garbage collector could delete it). This only works if the "transaction_storage" parameter is set to "File".',
			'default'             => 3600,
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'log_transactions' => [
			'type'                => 'bool',
			'description'         => 'Whether or not to enable the debug log for the transactions.',
			'default'             => false,
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'concurrent_lock_enabled' => [
			'type'                => 'bool',
			'description'         => 'Whether or not to activate the locking mechanism in order to prevent concurrent edition of the same object.',
			'default'             => false,
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'concurrent_lock_expiration_delay' => [
			'type'                => 'integer',
			'description'         => 'Delay (in seconds) for a concurrent lock to expire',
			'default'             => 120,
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'concurrent_lock_override_profiles' => [
			'type'                => 'array',
			'description'         => 'The list of profiles allowed to "kill" a lock',
			'default'             => ['Administrator'],
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'force_transition_confirmation' => [
			'type'                => 'bool',
			'description'         => 'If set to true force confirmation in all transition even if there is no field to complete',
			'default'             => false,
			'value'               => false,
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'html_sanitizer' => [
			'type'                => 'string',
			'description'         => 'The class to use for HTML sanitization: HTMLDOMSanitizer, HTMLPurifierSanitizer or HTMLNullSanitizer',
			'default'             => 'HTMLDOMSanitizer',
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'svg_sanitizer' => [
			'type' => 'string',
			'description' => 'The class to use for SVG sanitization : allow to provide a custom made sanitizer',
			'default' => 'SVGDOMSanitizer',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'inline_image_max_display_width' => [
			'type'                => 'integer',
			'description'         => 'The maximum width (in pixels) when displaying images inside an HTML formatted attribute. Images will be displayed using this this maximum width.',
			'default'             => '250',
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => true,
		],
		'inline_image_max_storage_width' => [
			'type'                => 'integer',
			'description'         => 'The maximum width (in pixels) when uploading images to be used inside an HTML formatted attribute. Images larger than the given size will be downsampled before storing them in the database.',
			'default'             => '1600',
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => true,
		],
		'draft_attachments_lifetime' => [
			'type'                => 'integer',
			'description'         => 'Lifetime (in seconds) of drafts\' attachments and inline images: after this duration, the garbage collector will delete them.',
			'default'             => 86400,
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'date_and_time_format' => [
			'type' => 'array',
			'description' => 'Format for date and time display (per language)',
			'default' => ['default' => ['date' => 'Y-m-d', 'time' => 'H:i:s', 'date_time' => '$date $time']],
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'compatibility.include_moved_js_files' => [
			'type' => 'bool',
			'description' => 'Include back JS files which are now only included when necessary to ease usage of not migrated extensions',
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'compatibility.include_deprecated_js_files' => [
			'type' => 'bool',
			'description' => 'Include the deprecated JS files (in iTop previous version) to ease usage of not migrated extensions',
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'compatibility.include_moved_css_files' => [
			'type' => 'bool',
			'description' => 'Include back CSS files which are now only included when necessary to ease usage of not migrated extensions',
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'compatibility.include_deprecated_css_files' => [
			'type' => 'bool',
			'description' => 'Include the deprecated CSS files (in iTop previous version) to ease usage of not migrated extensions',
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'navigation_menu.show_menus_count' => [
			'type' => 'bool',
			'description' => 'Display count badges for OQL menu entries',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'navigation_menu.show_organization_filter' => [
			'type' => 'bool',
			'description' => 'Display organization filter in menu',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'quick_create.enabled' => [
			'type' => 'bool',
			'description' => 'Whether or not the quick create is enabled',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'quick_create.max_autocomplete_results' => [
			'type' => 'integer',
			'description' => 'Max. number of elements returned by the autocomplete',
			'default' => 10,
			'value' => 10,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'quick_create.show_history' => [
			'type' => 'bool',
			'description' => 'Whether or not to display the elements in the history',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'quick_create.max_history_results' => [
			'type' => 'integer',
			'description' => 'Max. number of elements in the history',
			'default' => 10,
			'value' => 10,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'global_search.enabled' => [
			'type' => 'bool',
			'description' => 'Whether or not the global search is enabled',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'global_search.show_history' => [
			'type' => 'bool',
			'description' => 'Whether or not to display the elements in the history',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'global_search.max_history_results' => [
			'type' => 'integer',
			'description' => 'Max. number of elements in the history.',
			'default' => 10,
			'value' => 10,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'breadcrumb.enabled' => [
			'type' => 'bool',
			'description' => 'Whether or not the breadcrumbs is enabled',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'breadcrumb.max_count' => [
			'type' => 'integer',
			'description' => 'Maximum number of items kept in the history breadcrumb. Set it to 0 to entirely disable the breadcrumb.',
			'default' => 8,
			'value' => 8,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'activity_panel.datetimes_reformat_limit' => [
			'type' => 'integer',
			'description' => 'Limit (in days) for the dates / times to be displayed in a relative format (eg. "2 days ago") instead of in absolute format (eg. "2021-05-01 10:00"). After that limit, they will all be displayed in absolute format using the "date_and_time_format" parameter.',
			'default' => 7,
			'value' => 7,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'activity_panel.prefilter_only_current_log' => [
			'type' => 'bool',
			'description' => 'Whether the "Logs" filter should only be set to the log from the current tab or to all of them.',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'activity_panel.prefilter_state_changes_on_logs' => [
			'type' => 'bool',
			'description' => 'Whether the "State changes" filter should be set by default on all log tabs.',
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'activity_panel.prefilter_edits_on_logs' => [
			'type' => 'bool',
			'description' => 'Whether the "Edits" filter should be set by default on all log tabs.',
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'activity_panel.hide_avatars' => [
			'type' => 'array',
			'description' => 'GUIs IDs ("backoffice", "itop-portal" for the standard end-users portal, ...) in which the user avatars should be hidden and replaced if possible by their initials (eg. array("backoffice", "itop-portal", "another-portal-id"))',
			'default' => [],
			'value' => [],
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'activity_panel.show_author_name_below_entries' => [
			'type' => 'bool',
			'description' => 'Whether or not to show the author friendlyname next to the date on the last entry.',
			'default' => false,
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'activity_panel.lock_watcher_period' => [
			'type' => 'integer',
			'description' => 'Period (in second) between lock status update.',
			'default' => 30,
			'value' => 30,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'activity_panel.entry_form_opened_by_default' => [
			'type' => 'bool',
			'description' => 'Whether or not the new entry form will be automatically opened when viewing an object.',
			'default' => false,
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'mentions.allowed_classes' => [
			'type' => 'array',
			'description' => 'Classes which can be mentioned through the autocomplete in the caselogs. Key of the array must be a single character that will trigger the autocomplete, value must be a DM class (eg. "@" => "Person", "?" => "FAQ")',
			'default' => [
				'@' => 'Person',
			],
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'obsolescence.show_obsolete_data' => [
			'type' => 'bool',
			'description' => 'Default value for the user preference "show obsolete data"',
			'default' => false,
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'obsolescence.date_update_interval' => [
			'type' => 'integer',
			'description' => 'Delay in seconds between two refreshes of the obsolescence dates.',
			'default' => 600,
			'value' => 600,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'user_preferences.allow_backoffice_theme_override' => [
			'type' => 'bool',
			'description' => 'Whether the user can choose which theme to use in the backoffice. If set to false, all users will have the theme defined in "backoffice_default_theme"',
			'default' => true,
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'secure_rest_services' => [
			'type' => 'bool',
			'description' => 'When set to true, only the users with the profile "REST Services User" are allowed to use the REST web services.',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'allow_rest_services_via_tokens' => [
			'type' => 'bool',
			'description' => 'When set to true, REST endpoint token authorization works even with secure_rest_services set.',
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'search_manual_submit' => [
			'type' => 'bool',
			'description' => 'Force manual submit of search all requests',
			'default' => false,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'optimize_requests_for_join_count' => [
			'type' => 'bool',
			'description' => 'Optimize request joins to minimize the count (default is true, try to set it to false in case of performance issues)',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'high_cardinality_classes' => [
			'type' => 'array',
			'description' => 'List of classes with high cardinality (Force manual submit of search)',
			'default' => [],
			'value' => [],
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'newsroom_enabled' => [
			'type' => 'bool',
			'description' => 'Whether or not the whole newsroom is enabled',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'notifications.itop.read_notification_retention' => [
			'type' => 'integer',
			'description' => 'Duration in days after which iTop read notifications will be deleted',
			'default' => 182,
			'value' => 182,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'notifications.itop.send_asynchronously' => [
			'type' => 'bool',
			'description' => 'If true then iTop notifications will be sent asynchronously',
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'notifications.itop.newsroom_cache_time' => [
			'type' => 'integer',
			'description' => 'Duration in min between each fetch for notifications in newsroom',
			'default' => 5,
			'value' => 5,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'notifications.last_executions_days' => [
			'type' => 'integer',
			'description' => 'Number of days to display in the Action\'s last executions tab (0 means no limit)',
			'default' => 30 + 31, // 2 months
			'value' => 61,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'regenerate_session_id_enabled' => [
			'type' => 'bool',
			'description' => 'If true then session id will be regenerated on each login, to prevent session fixation.',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'query_cache_enabled' => [
			'type' => 'bool',
			'description' => 'If set, DBSearch will use cache for query generation',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'expression_cache_enabled' => [
			'type' => 'bool',
			'description' => 'If set, DBSearch will use cache for query expression generation',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'log_kpi_record_oql' => [
			'type' => 'integer',
			'description' => '1 => Record OQL requests and parameters',
			'default' => 0,
			'value' => 0,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'backoffice_default_theme' => [
			'type' => 'string',
			'description' => 'Default theme used for '.ITOP_APPLICATION_SHORT.'\'s console',
			'default' => 'fullmoon',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'security_header_xframe' => [
			'type' => 'string',
			'description' => 'Value of the X-Frame-Options HTTP header sent by iTop. Possible values : DENY, SAMEORIGIN, or empty string.',
			'default' => 'SAMEORIGIN',
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'security.enable_header_xcontent_type_options' => [
			'type' => 'bool',
			'description' => 'If set to false, iTop will stop sending the X-Content-Type-Options HTTP header. This header could trigger CORB protection on certain resources (JSON, XML, HTML, text) therefore blocking them.',
			'default' => true,
			'value' => '',
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'security.disable_inline_documents_sandbox' => [
			'type' => 'bool',
			'description' => 'If true then the sandbox for documents displayed in a browser tab will be disabled; enabling scripts and other interactive content. Note that setting this to true will open the application to potential XSS attacks!',
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'security.disable_mandatory_authentication_for_inline_images' => [
			'type'                => 'bool',
			'description' => 'If true then image access does not require user authentication, provided the image\'s secret is valid. Note that setting this to true gives a less secure access to inline images!',
			'default'             => false,
			'value'               => false,
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'security.disable_joined_classes_filter' => [
			'type'                => 'bool',
			'description'         => 'If true, scope filters aren\'t applied to joined classes or union classes not directly listed in the SELECT clause.',
			'default'             => false,
			'value'               => false,
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'security.hide_administrators' => [
			'type'                => 'bool',
			'description'         => 'If true, non-administrator users will not be able to see the administrator accounts, the Administrator profile and the links between the administrator accounts and their profiles.',
			'default'             => true,
			'value'               => true,
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'security.disable_exec_forced_login_for_all_enpoints' => [
			'type'                => 'bool',
			'description'         => 'If true, when no delegated authentication module is defined, no login will be forced on modules exec endpoints',
			'default'             => false,
			'value'               => false,
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'security.post_requests.allowed_protocols' => [
			'type'                => 'string',
			'description'         => 'List of allowed protocols that will be used for post requests. Allowed values: dict, file, ftp, ftps, gopher, http, https, imap, imaps, ldap, ldaps, mqtt, pop3, pop3s, rtsp, scp, sftp, smtp, smtps, telnet, tftp',
			'default'             => 'http,https,ftp,ftps,sftp',
			'value'               => 'http,https,ftp,ftps,sftp',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'behind_reverse_proxy' => [
			'type' => 'bool',
			'description' => 'If true, then proxies custom header (X-Forwarded-*) are taken into account. Use only if the webserver is not publicly accessible (reachable only by the reverse proxy)',
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => true,
		],
		'developer_mode.enabled' => [
			'type'                => 'bool',
			'description'         => 'If true then unlocks dev env functionalities, see \utils::IsDevelopmentEnvironment',
			'default'             => null,
			'value'               => null,
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'developer_mode.interface_cache.enabled' => [
			'type'                => 'bool',
			'description'         => 'If true then InterfaceDiscovery uses dynamic cache (in developer_mode)',
			'default'             => false,
			'value'               => false,
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'theme.enable_precompilation' => [
			'type' => 'bool',
			'description' => 'If false, theme compilation will not use any precompiled file setup optimization.)',
			'default' => true,
			'value' => true,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'theme.force_signature_check_at_runtime' => [
			'type' => 'bool',
			'description' => 'If true, checking that the current theme signature matches the compiled file -to recompile it if necessary- will be done for each page. This can slow the application, only use it if you are experiencing issues while customizing a theme.)',
			'default' => false,
			'value' => false,
			'source_of_value' => '',
			'show_in_conf_sample' => false,
		],
		'setup.launch_button.enabled' => [
			'type'                => 'bool',
			'description'         => 'If true displays in the Application Upgrade screen a button allowing to launch the setup in a single click (no more manual config file permission change needed)',
			'default'             => null,
			'value'               => false,
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'audit.enable_selection_landing_page' => [
			'type'                => 'bool',
			'description'         => 'If true audit categories must be selected before results are computed (use this setting in case of a lot of audit categories)',
			'default'             => true,
			'value'               => true,
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
		'application.secret' => [
			'type'                => 'string',
			'description'         => 'Application secret, uses this value for encrypting the cookies used in the remember me functionality and for creating signed URIs when using ESI (Edge Side Includes).',
			'default'             => '',
			'value'               => '',
			'source_of_value'     => '',
			'show_in_conf_sample' => false,
		],
	];

	public function IsProperty($sPropCode)
	{
		return (array_key_exists($sPropCode, $this->m_aSettings));
	}

	/**
	 * @return string identifier that can be used for example to name WebStorage/SessionStorage keys (they
	 *     are related to a whole domain, and a domain can host multiple itop)
	 *     Beware: do not expose server side information to the client !
	 * @throws \Exception
	 */
	public function GetItopInstanceid()
	{
		return md5(utils::GetAbsoluteUrlAppRoot()
			.'==='.$this->Get('db_host')
			.'/'.$this->Get('db_name')
			.'/'.$this->Get('db_subname'));
	}

	public function GetDescription($sPropCode)
	{
		return $this->m_aSettings[$sPropCode];
	}

	/**
	 * @param string $sPropCode
	 * @param mixed $value
	 * @param string $sSourceDesc mandatory for variables with show_in_conf_sample=false
	 * @param bool $bCanOverride whether the written to file value can still be the non evaluated version on must be the literal
	 *
	 * @throws \CoreException
	 * @throws \ConfigException if the parameter is managed in the sensitive configuration file and the value differs
	 * @since 3.2.5 N°10293 sensitive parameters
	 */
	public function Set($sPropCode, $value, $sSourceDesc = 'unknown', $bCanOverride = false)
	{
		$sType = $this->m_aSettings[$sPropCode]['type'];

		$value = $this->oConfigPlaceholdersResolver->Resolve($value);
		$value = static::CastSettingValue($sPropCode, $sType, $value);

		if ($this->IsSensitiveGuarded($sPropCode)) {
			// N°10293: no-op when unchanged (setup replays the same values), refused otherwise
			if ($value !== static::CastSettingValue($sPropCode, $sType, $this->GetSensitiveEffectiveValue($sPropCode))) {
				throw new ConfigException('This parameter is managed in the sensitive configuration file and cannot be modified here', ['key' => $sPropCode]);
			}
			return;
		}

		if ($this->m_aSettings[$sPropCode]['value'] == $value) {
			//when you set the exact same value than the previous one, then, you still can preserve the non evaluated version and so on preserve vars/jokers.
			$bCanOverride = true;
		}

		$this->m_aSettings[$sPropCode]['value'] = $value;
		$this->m_aSettings[$sPropCode]['source_of_value'] = $sSourceDesc;
		$this->m_aCanOverrideSettings[$sPropCode] = $bCanOverride;
	}

	/**
	 * @throws \CoreException
	 * @since 3.2.5 N°10293
	 */
	protected static function CastSettingValue(string $sPropCode, string $sType, $value)
	{
		switch ($sType) {
			case 'bool':
				return (bool)$value;
			case 'string':
				return (string)$value;
			case 'integer':
				return (int)$value;
			case 'float':
				return (float)$value;
			case 'array':
				return $value;
			default:
				throw new CoreException('Unknown type for setting', ['property' => $sPropCode, 'type' => $sType]);
		}
	}

	/**
	 * @param string $sPropCode
	 *
	 * @return mixed
	 */
	public function Get($sPropCode)
	{
		return $this->m_aSettings[$sPropCode]['value'];
	}

	/**
	 * @return mixed
	 *
	 * @since 3.0.1 N°4515
	 */
	public function GetDefault(string $sPropCode)
	{
		return $this->m_aSettings[$sPropCode]['default'];
	}

	/**
	 * Whether the $sPropCode parameter has a custom value or the default one.
	 *
	 * @param string $sPropCode
	 *
	 * @return bool true if the $sPropCode parameter has been customized, false if it is the default value.
	 * @since 3.0.0
	 */
	public function IsCustomValue(string $sPropCode): bool
	{
		return $this->m_aSettings[$sPropCode]['value'] !== $this->m_aSettings[$sPropCode]['default'];
	}

	/**
	 * Event log options (see LOG_... definition)
	 */
	// Those variables will be deprecated later, when the transition to ...Get('my_setting') will be done
	protected $m_bLogGlobal;
	protected $m_bLogNotification;
	protected $m_bLogIssue;
	protected $m_bLogWebService;
	protected $m_bQueryCacheEnabled; // private setting

	/**
	 * @var integer Number of elements to be displayed when there are more than m_iMaxDisplayLimit elements
	 */
	protected $m_iMinDisplayLimit;
	/**
	 * @var integer Max number of elements before truncating the display
	 */
	protected $m_iMaxDisplayLimit;

	/**
	 * @var integer Number of seconds between two reloads of the display (standard)
	 */
	protected $m_iStandardReloadInterval;

	/**
	 * @var integer Number of seconds between two reloads of the display (fast)
	 */
	protected $m_iFastReloadInterval;

	/**
	 * @var boolean Whether or not a secure connection is required for using the application.
	 *              If set, any attempt to connect to an iTop page with http:// will be redirected
	 *              to https://
	 */
	protected $m_bSecureConnectionRequired;

	/**
	 * @var string Langage code, default if the user language is undefined
	 */
	protected $m_sDefaultLanguage;

	/**
	 * @var string Type of login process allowed: form|basic|url|external
	 */
	protected $m_sAllowedLoginTypes;

	/**
	 * @var string Encryption key used for all attributes of type "encrypted string". Can be set to a random value
	 *             unless you want to import a database from another iTop instance, in which case you must use
	 *             the same encryption key in order to properly decode the encrypted fields
	 */
	protected $m_sEncryptionKey;

	/**
	 * @var string Encryption key used for all attributes of type "encrypted string". Can be set to a random value
	 *             unless you want to import a database from another iTop instance, in which case you must use
	 *             the same encryption key in order to properly decode the encrypted fields
	 */
	protected $m_sEncryptionLibrary;

	/**
	 * @var array Additional character sets to be supported by the interactive CSV import
	 *            'iconv_code' => 'display name'
	 */
	protected $m_aCharsets;

	/**
	 * @var integer Password hash algorithm to use.
	 */
	protected $m_iPasswordHashAlgo;

	/**
	 * Symfony uses this value for encrypting the cookies used in the remember me functionality and for creating signed URIs when using ESI (Edge Side Includes).
	 *
	 * @see https://symfony.com/doc/current/reference/configuration/framework.html#secret
	 * @since 3.2.0 - N°6934 - Symfony 6.4 - upgrade Symfony bundles to 6.4
	 * @var string
	 */
	protected $m_sAppSecret;

	/**
	 * Config constructor.
	 *
	 * @param string|null $sConfigFile
	 * @param bool $bLoadConfig
	 * @param \Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore|null $oSensitiveStore sensitive configuration file to use instead of the one of the environment of the config file
	 *
	 * @throws \ConfigException
	 * @throws \CoreException
	 * @since 3.2.5 N°10293 $oSensitiveStore
	 */
	public function __construct($sConfigFile = null, $bLoadConfig = true, ?SensitiveConfigStore $oSensitiveStore = null)
	{
		$this->oConfigPlaceholdersResolver = new ConfigPlaceholdersResolver();

		$this->m_sFile = $sConfigFile;
		if (is_null($sConfigFile)) {
			$bLoadConfig = false;
		}

		$this->m_aAddons = [
			// Default AddOn, always present can be moved to an official iTop Module later if needed
			'user rights' => 'addons/userrights/userrightsprofile.class.inc.php',
		];

		foreach ($this->m_aSettings as $sPropCode => $aSettingInfo) {
			$this->m_aSettings[$sPropCode]['value'] = $aSettingInfo['default'];
		}

		$this->m_bLogGlobal = DEFAULT_LOG_GLOBAL;
		$this->m_bLogNotification = DEFAULT_LOG_NOTIFICATION;
		$this->m_bLogIssue = DEFAULT_LOG_ISSUE;
		$this->m_bLogWebService = DEFAULT_LOG_WEB_SERVICE;
		$this->m_iMinDisplayLimit = DEFAULT_MIN_DISPLAY_LIMIT;
		$this->m_iMaxDisplayLimit = DEFAULT_MAX_DISPLAY_LIMIT;
		$this->m_iStandardReloadInterval = DEFAULT_STANDARD_RELOAD_INTERVAL;
		$this->m_iFastReloadInterval = DEFAULT_FAST_RELOAD_INTERVAL;
		$this->m_bSecureConnectionRequired = DEFAULT_SECURE_CONNECTION_REQUIRED;
		$this->m_sDefaultLanguage = 'EN US';
		$this->m_sAllowedLoginTypes = DEFAULT_ALLOWED_LOGIN_TYPES;
		$this->m_aCharsets = [];
		$this->m_bQueryCacheEnabled = DEFAULT_QUERY_CACHE_ENABLED;
		$this->m_iPasswordHashAlgo = DEFAULT_HASH_ALGO;
		$this->m_sAppSecret = bin2hex(random_bytes(16));

		//define default encryption params according to php install
		$aEncryptParams = SimpleCrypt::GetNewDefaultParams();
		$this->m_sEncryptionLibrary = isset($aEncryptParams['lib']) ? $aEncryptParams['lib'] : DEFAULT_ENCRYPTION_LIB;
		$this->m_sEncryptionKey = isset($aEncryptParams['key']) ? $aEncryptParams['key'] : DEFAULT_ENCRYPTION_KEY;

		$this->m_aModuleSettings = [];

		$oSensitiveStore ??= $this->ResolveSensitiveStoreForFile($sConfigFile);
		if ($oSensitiveStore !== null) {
			$this->DoBindSensitiveConfigStore($oSensitiveStore);
		}

		if ($bLoadConfig) {
			$this->Load($sConfigFile);
			$this->Verify();
		}
		$this->bSensitiveGuardEnabled = true;

		// Application root url: set a default value, then normalize it
		/*
		 * Does not work in CLI/unattended mode
				$sAppRootUrl = trim($this->Get('app_root_url'));
				if (strlen($sAppRootUrl) == 0)
				{
					$sAppRootUrl = utils::GetDefaultUrlAppRoot();
				}
				if (substr($sAppRootUrl, -1, 1) != '/')
				{
					$sAppRootUrl .= '/';
				}
				$this->Set('app_root_url', $sAppRootUrl);
		 */
	}

	/**
	 * @param string $sPurpose
	 * @param string $sFileName
	 *
	 * @throws \ConfigException
	 */
	protected function CheckFile($sPurpose, $sFileName)
	{
		if (!file_exists($sFileName)) {
			throw new ConfigException("Could not find $sPurpose file", ['file' => $sFileName]);
		}
		if (!is_readable($sFileName)) {
			throw new ConfigException(
				"Could not read $sPurpose file (the file exists but cannot be read). Do you have the rights to access this file?",
				['file' => $sFileName]
			);
		}
	}

	/**
	 * @param string $sConfigFile
	 *
	 * @throws \ConfigException
	 * @throws \CoreException
	 */
	protected function Load($sConfigFile)
	{
		$this->CheckFile('configuration', $sConfigFile);

		$sConfigCode = trim(file_get_contents($sConfigFile));

		// Variables created when doing an eval() on the config file
		/** @var array $MySettings */
		$MySettings = null;
		/** @var array $MyModuleSettings */
		$MyModuleSettings = null;
		/** @var array $MyModules */
		$MyModules = null;

		// This does not work on several lines
		// preg_match('/^<\\?php(.*)\\?'.'>$/', $sConfigCode, $aMatches)...
		// So, I've implemented a solution suggested in the PHP doc (search for phpWrapper)
		try {
			ob_start();
			eval('?'.'>'.trim($sConfigCode));
			$sNoise = trim(ob_get_contents());
			ob_end_clean();
		} catch (Error $e) {
			// PHP 7
			throw new ConfigException(
				'Error in configuration file',
				['file' => $sConfigFile, 'error' => $e->getMessage().' at line '.$e->getLine()]
			);
		} catch (Exception $e) {
			// well, never reach in case of parsing error :-(
			// will be improved in PHP 6 ?
			throw new ConfigException(
				'Error in configuration file',
				['file' => $sConfigFile, 'error' => $e->getMessage()]
			);
		}
		if (strlen($sNoise) > 0) {
			// Note: sNoise is an html output, but so far it was ok for me (e.g. showing the entire call stack)
			throw new ConfigException(
				'Syntax error in configuration file',
				['file' => $sConfigFile, 'error' => '<tt>'.utils::EscapeHtml($sNoise, ENT_QUOTES).'</tt>']
			);
		}

		if (!isset($MySettings) || !is_array($MySettings)) {
			throw new ConfigException(
				'Missing array in configuration file',
				['file' => $sConfigFile, 'expected' => '$MySettings']
			);
		}

		if (!array_key_exists('addons', $MyModules)) {
			throw new ConfigException(
				'Missing item in configuration file',
				['file' => $sConfigFile, 'expected' => '$MyModules[\'addons\']']
			);
		}
		if (!array_key_exists('user rights', $MyModules['addons'])) {
			// Add one, by default
			$MyModules['addons']['user rights'] = '/addons/userrights/userrightsnull.class.inc.php';
		}

		$this->m_aAddons = $MyModules['addons'];

		foreach ($MySettings as $sPropCode => $rawvalue) {
			if ($this->IsSensitive($sPropCode)) {
				continue; // N°10293: ignored, read from the sensitive store (see ApplySensitiveStore)
			}
			if ($this->IsProperty($sPropCode)) {
				if (is_string($rawvalue)) {
					$value = trim($rawvalue);
				} else {
					$value = $rawvalue;
				}
				$this->Set($sPropCode, $value, $sConfigFile, true);
			}
		}

		if (file_exists(READONLY_MODE_FILE)) {
			$this->Set('access_mode', ACCESS_READONLY, READONLY_MODE_FILE);
		}

		$this->m_bLogGlobal = isset($MySettings['log_global']) ? (bool)trim($MySettings['log_global']) : DEFAULT_LOG_GLOBAL;
		$this->m_bLogNotification = isset($MySettings['log_notification']) ? (bool)trim($MySettings['log_notification']) : DEFAULT_LOG_NOTIFICATION;
		$this->m_bLogIssue = isset($MySettings['log_issue']) ? (bool)trim($MySettings['log_issue']) : DEFAULT_LOG_ISSUE;
		$this->m_bLogWebService = isset($MySettings['log_web_service']) ? (bool)trim($MySettings['log_web_service']) : DEFAULT_LOG_WEB_SERVICE;
		$this->m_bQueryCacheEnabled = isset($MySettings['query_cache_enabled']) ? (bool)trim($MySettings['query_cache_enabled']) : DEFAULT_QUERY_CACHE_ENABLED;

		$this->m_iMinDisplayLimit = isset($MySettings['min_display_limit']) ? trim($MySettings['min_display_limit']) : DEFAULT_MIN_DISPLAY_LIMIT;
		$this->m_iMaxDisplayLimit = isset($MySettings['max_display_limit']) ? trim($MySettings['max_display_limit']) : DEFAULT_MAX_DISPLAY_LIMIT;
		$this->m_iStandardReloadInterval = isset($MySettings['standard_reload_interval']) ? trim($MySettings['standard_reload_interval']) : DEFAULT_STANDARD_RELOAD_INTERVAL;
		$this->m_iFastReloadInterval = isset($MySettings['fast_reload_interval']) ? trim($MySettings['fast_reload_interval']) : DEFAULT_FAST_RELOAD_INTERVAL;
		$this->m_bSecureConnectionRequired = isset($MySettings['secure_connection_required']) ? (bool)trim($MySettings['secure_connection_required']) : DEFAULT_SECURE_CONNECTION_REQUIRED;

		$this->m_aModuleSettings = isset($MyModuleSettings) ? $MyModuleSettings : [];

		$this->m_sDefaultLanguage = isset($MySettings['default_language']) ? trim($MySettings['default_language']) : 'EN US';
		$this->m_sAllowedLoginTypes = isset($MySettings['allowed_login_types']) ? trim($MySettings['allowed_login_types']) : DEFAULT_ALLOWED_LOGIN_TYPES;
		$this->m_sEncryptionKey = isset($MySettings['encryption_key']) ? trim($MySettings['encryption_key']) : $this->m_sEncryptionKey;
		$this->m_sEncryptionLibrary = isset($MySettings['encryption_library']) ? trim($MySettings['encryption_library']) : $this->m_sEncryptionLibrary;
		$this->m_aCharsets = isset($MySettings['csv_import_charsets']) ? $MySettings['csv_import_charsets'] : [];
		$this->m_iPasswordHashAlgo = isset($MySettings['password_hash_algo']) ? $MySettings['password_hash_algo'] : $this->m_iPasswordHashAlgo;
		$this->m_sAppSecret = isset($MySettings['application.secret']) ? trim($MySettings['application.secret']) : $this->m_sAppSecret;

		if ($this->bSensitiveStoreExists) {
			$this->ApplySensitiveStore($MySettings, $MyModuleSettings ?? []);
		}
	}

	/**
	 * N°10293: a sensitive parameter is read from the sensitive store. When it is absent from the store but still defined
	 * in the config file (not moved yet), the value of the config file is used and a warning is logged.
	 * Values of the config file for the other sensitive parameters are dropped (and reported as "shadowed").
	 *
	 * @throws \ConfigException
	 * @throws \CoreException
	 */
	private function ApplySensitiveStore(array $aFileSettings, array $aFileModuleSettings): void
	{
		$aShadowed = [];
		$this->aShadowedSensitiveValues = [];
		$this->aModuleSettingsOnlyInStore = [];
		foreach ($this->GetConcreteSensitiveKeys($aFileModuleSettings) as $sId) {
			$aKind = $this->GetSensitiveIdKind($sId);
			switch ($aKind[0]) {
				case 'core':
				case 'legacy':
					if (array_key_exists($sId, $aFileSettings)) {
						$aShadowed[] = $sId;
						$this->aShadowedSensitiveValues[$sId] = is_string($aFileSettings[$sId]) ? trim($aFileSettings[$sId]) : $aFileSettings[$sId];
					}
					if ($aKind[0] === 'legacy') {
						$this->m_sEncryptionKey = $this->GetSensitiveEffectiveValue($sId);
						break;
					}
					$this->m_aSettings[$sId]['value'] = static::CastSettingValue($sId, $this->m_aSettings[$sId]['type'], $this->GetSensitiveEffectiveValue($sId));
					if ($this->oSensitiveStore->Has($sId)) {
						$this->m_aSettings[$sId]['source_of_value'] = $this->oSensitiveStore->GetPath();
					} else {
						$this->m_aSettings[$sId]['source_of_value'] = array_key_exists($sId, $this->aShadowedSensitiveValues) ? (string)$this->m_sFile : '';
					}
					$this->m_aCanOverrideSettings[$sId] = false;
					break;

				case 'module':
					// The value of a key inside a setting is merged into the value of the setting
					if (static::HasSensitiveModuleValue($aFileModuleSettings, $aKind)) {
						$aShadowed[] = $sId;
						$this->aShadowedSensitiveValues[$sId] = static::GetSensitiveModuleValue($aFileModuleSettings, $aKind);
					}
					if ($this->oSensitiveStore->Has($sId)) {
						if (($aKind[3] !== []) && !static::HasSensitiveModuleValue($aFileModuleSettings, [null, $aKind[1], $aKind[2], []])) {
							$this->aModuleSettingsOnlyInStore[$aKind[1].'.'.$aKind[2]] = true;
						}
						static::SetSensitiveModuleValue($this->m_aModuleSettings, $aKind, $this->oSensitiveStore->Get($sId));
					} elseif (!array_key_exists($sId, $this->aShadowedSensitiveValues)) {
						static::UnsetSensitiveModuleValue($this->m_aModuleSettings, $aKind);
					}
					break;
			}
		}
		sort($aShadowed);
		$this->aShadowedSensitiveKeys = $aShadowed;
		$this->LogSensitiveKeysReadFromConfigFile();
	}

	/**
	 * Log (once per process and file) the sensitive parameters that are still read from the config file. Never their values.
	 */
	private function LogSensitiveKeysReadFromConfigFile(): void
	{
		static $aAlreadyLogged = [];

		$aKeys = $this->GetSensitiveKeysReadFromConfigFile();
		$sSignature = $this->m_sFile.'|'.implode(',', $aKeys);
		if (count($aKeys) === 0 || isset($aAlreadyLogged[$sSignature])) {
			return;
		}
		$aAlreadyLogged[$sSignature] = true;
		IssueLog::Warning('Sensitive parameters are read from the configuration file because they are absent from the sensitive configuration file. Run the setup, or setup/validate-sensitive-config.php --fix, to move them.', LogChannels::SECURITY, [
			'file' => $this->m_sFile,
			'keys' => $aKeys,
		]);
	}

	/**
	 * @param string $sId concrete identifier (see {@see SensitiveId})
	 *
	 * @return array{0: string, 1?: string, 2?: string, 3?: string[]} ['core'] | ['legacy'] | ['module', module, property, keys inside the value] | ['unknown']
	 */
	private function GetSensitiveIdKind(string $sId): array
	{
		[$sName, $aPath] = SensitiveId::Split($sId);
		if ($this->IsProperty($sName) || in_array($sName, SensitiveParameters::LEGACY_BASELINE, true)) {
			if ($aPath !== []) {
				// Only the value of a module setting can be split
				return ['unknown'];
			}

			return $this->IsProperty($sName) ? ['core'] : ['legacy'];
		}
		if (SensitiveId::IsPattern($sId)) {
			return ['unknown'];
		}
		$iPos = strpos($sName, '.');
		if ($iPos > 0 && $iPos < strlen($sName) - 1) {
			return ['module', substr($sName, 0, $iPos), substr($sName, $iPos + 1), $aPath];
		}

		return ['unknown'];
	}

	/**
	 * @param array $aModuleSettings $MyModuleSettings
	 * @param array $aKind module kind (see {@see GetSensitiveIdKind()})
	 */
	private static function HasSensitiveModuleValue(array $aModuleSettings, array $aKind): bool
	{
		[, $sModule, $sProperty, $aPath] = $aKind;

		return isset($aModuleSettings[$sModule]) && is_array($aModuleSettings[$sModule]) && array_key_exists($sProperty, $aModuleSettings[$sModule])
			&& SensitiveId::HasIn($aModuleSettings[$sModule][$sProperty], $aPath);
	}

	/**
	 * @param array $aModuleSettings $MyModuleSettings
	 * @param array $aKind module kind (see {@see GetSensitiveIdKind()})
	 */
	private static function GetSensitiveModuleValue(array $aModuleSettings, array $aKind): mixed
	{
		[, $sModule, $sProperty, $aPath] = $aKind;

		return SensitiveId::GetIn($aModuleSettings[$sModule][$sProperty] ?? null, $aPath);
	}

	/**
	 * @param array $aModuleSettings $MyModuleSettings
	 * @param array $aKind module kind (see {@see GetSensitiveIdKind()})
	 */
	private static function SetSensitiveModuleValue(array &$aModuleSettings, array $aKind, mixed $value): void
	{
		[, $sModule, $sProperty, $aPath] = $aKind;
		if (!isset($aModuleSettings[$sModule]) || !is_array($aModuleSettings[$sModule])) {
			$aModuleSettings[$sModule] = [];
		}
		if (!array_key_exists($sProperty, $aModuleSettings[$sModule])) {
			$aModuleSettings[$sModule][$sProperty] = null;
		}
		SensitiveId::SetIn($aModuleSettings[$sModule][$sProperty], $aPath, $value);
	}

	/**
	 * Remove the value. A setting whose value is left empty by the removal of its keys is removed, then a module left without setting.
	 *
	 * @param array $aModuleSettings $MyModuleSettings
	 * @param array $aKind module kind (see {@see GetSensitiveIdKind()})
	 */
	private static function UnsetSensitiveModuleValue(array &$aModuleSettings, array $aKind): void
	{
		[, $sModule, $sProperty, $aPath] = $aKind;
		if (!isset($aModuleSettings[$sModule]) || !is_array($aModuleSettings[$sModule]) || !array_key_exists($sProperty, $aModuleSettings[$sModule])) {
			return;
		}
		if ($aPath === []) {
			unset($aModuleSettings[$sModule][$sProperty]);
		} else {
			SensitiveId::UnsetIn($aModuleSettings[$sModule][$sProperty], $aPath);
			if ($aModuleSettings[$sModule][$sProperty] === []) {
				unset($aModuleSettings[$sModule][$sProperty]);
			}
		}
		if (empty($aModuleSettings[$sModule])) {
			unset($aModuleSettings[$sModule]);
		}
	}

	/**
	 * Concrete identifiers of the effective sensitive parameters: the wildcards are expanded on the keys of the given module settings,
	 * of the sensitive configuration file and of the given identifiers (see {@see SensitiveId::Expand()})
	 *
	 * @param array $aModuleSettings $MyModuleSettings
	 * @param string[] $aKnownIds other concrete identifiers matched by the wildcards
	 *
	 * @return string[]
	 */
	private function GetConcreteSensitiveKeys(array $aModuleSettings, array $aKnownIds = []): array
	{
		if (!$this->bSensitiveStoreExists) {
			return [];
		}

		return SensitiveId::Expand($this->oSensitiveParameters->GetEffective(), $aModuleSettings, array_merge($this->oSensitiveStore->GetKeys(), $aKnownIds));
	}

	/**
	 * @param string $sId "<module>.<setting>"
	 * @param mixed $value value of the setting
	 *
	 * @return string[] concrete identifiers of the sensitive keys inside the value of the setting, the setting itself not being sensitive
	 */
	private function GetSensitiveKeysInsideSetting(string $sId, mixed $value): array
	{
		if (!$this->bSensitiveStoreExists) {
			return [];
		}
		$aEntries = array_filter($this->oSensitiveParameters->GetEffective(), static fn (string $sEntry): bool => SensitiveId::HasPath($sEntry) && (SensitiveId::GetName($sEntry) === $sId));
		if ($aEntries === []) {
			return [];
		}
		[$sModule, $sProperty] = explode('.', $sId, 2);

		return SensitiveId::Expand($aEntries, [$sModule => [$sProperty => $value]], array_merge($this->oSensitiveStore->GetKeys(), $this->aShadowedSensitiveKeys));
	}

	/**
	 * Value that a sensitive parameter must have: the store value, or the declared default when absent (D-014)
	 *
	 * @throws \ConfigException when encryption_key is absent from the store (a random default would corrupt encrypted data)
	 */
	private function GetSensitiveEffectiveValue(string $sId)
	{
		$aKind = $this->GetSensitiveIdKind($sId);
		if ($this->oSensitiveStore->Has($sId)) {
			$value = $this->oSensitiveStore->Get($sId);

			return ($aKind[0] === 'legacy') ? (string)$value : $value;
		}
		if (array_key_exists($sId, $this->aShadowedSensitiveValues)) {
			// Not moved to the sensitive store yet
			$value = $this->oConfigPlaceholdersResolver->Resolve($this->aShadowedSensitiveValues[$sId]);

			return ($aKind[0] === 'legacy') ? (string)$value : $value;
		}
		switch ($aKind[0]) {
			case 'core':
				return $this->m_aSettings[$sId]['default'];
			case 'legacy':
				throw new ConfigException('Missing mandatory sensitive parameter in the sensitive configuration file', ['key' => $sId, 'file' => $this->oSensitiveStore->GetPath()]);
			default:
				return null;
		}
	}

	/**
	 * Hook allowing to resolve the sensitive store bound to a config file
	 *
	 * @throws \ConfigException
	 * @since 3.2.5 N°10293
	 */
	protected function ResolveSensitiveStoreForFile(?string $sConfigFile): ?SensitiveConfigStore
	{
		$sEnv = SensitiveConfigStore::GetEnvironmentFromConfigFile($sConfigFile);

		return ($sEnv === null) ? null : SensitiveConfigStore::ForEnvironment($sEnv);
	}

	private function DoBindSensitiveConfigStore(SensitiveConfigStore $oStore): void
	{
		$this->oSensitiveStore = $oStore;
		$this->bSensitiveStoreExists = $oStore->Exists();
		if ($this->bSensitiveStoreExists) {
			// Validate the store right away (fail closed) and read the local overrides
			$oStore->GetValues();
			$this->oSensitiveParameters = $this->LoadSensitiveParameters($oStore->GetLocalFilePath());
		} else {
			$this->oSensitiveParameters = null;
		}
	}

	/**
	 * Late binding (e.g. setup writing a config built from scratch): values are NOT applied,
	 * but the write guard is enabled and {@see WriteToFile()} checks the values against the store.
	 *
	 * @throws \ConfigException
	 * @since 3.2.5 N°10293
	 */
	public function BindSensitiveConfigStore(SensitiveConfigStore $oStore): void
	{
		$this->DoBindSensitiveConfigStore($oStore);
		$this->bSensitiveGuardEnabled = true;
	}

	/**
	 * Late binding of an existing store to a configuration that has not been loaded from the config file of its environment (setup of a new
	 * installation while the sensitive configuration file already exists): the store is the reference, as when the config file is loaded.
	 * Its values replace the ones of this configuration. A sensitive parameter that is not in the store, and that has a specific value in this
	 * configuration, is kept in the config file (see {@see PreserveShadowedSensitiveKeys()}), as when it is not moved to the store yet.
	 *
	 * @return string[] names of the parameters whose value has been replaced by the one of the store
	 * @throws \ConfigException
	 * @throws \CoreException
	 * @since 3.2.5 N°10293
	 */
	public function AdoptSensitiveConfigStore(SensitiveConfigStore $oStore): array
	{
		$this->BindSensitiveConfigStore($oStore);
		if (!$this->bSensitiveStoreExists) {
			return [];
		}

		$aReplaced = [];
		foreach ($this->GetConcreteSensitiveKeys($this->m_aModuleSettings) as $sId) {
			$aKind = $this->GetSensitiveIdKind($sId);
			if (!in_array($aKind[0], ['core', 'legacy', 'module'], true)) {
				continue;
			}
			$bInStore = $oStore->Has($sId);
			if ($aKind[0] === 'module') {
				if ($bInStore) {
					$value = $this->GetSensitiveEffectiveValue($sId);
					if (!static::HasSensitiveModuleValue($this->m_aModuleSettings, $aKind) || (static::GetSensitiveModuleValue($this->m_aModuleSettings, $aKind) !== $value)) {
						$aReplaced[] = $sId;
					}
					static::SetSensitiveModuleValue($this->m_aModuleSettings, $aKind, $value);
				}
				continue;
			}

			$bCore = ($aKind[0] === 'core');
			$current = $bCore ? static::CastSettingValue($sId, $this->m_aSettings[$sId]['type'], $this->m_aSettings[$sId]['value']) : $this->m_sEncryptionKey;
			if ($bInStore) {
				$value = $bCore
					? static::CastSettingValue($sId, $this->m_aSettings[$sId]['type'], $this->GetSensitiveEffectiveValue($sId))
					: $this->GetSensitiveEffectiveValue($sId);
				if ($value !== $current) {
					$aReplaced[] = $sId;
				}
				if ($bCore) {
					$this->m_aSettings[$sId]['value'] = $value;
					$this->m_aSettings[$sId]['source_of_value'] = $oStore->GetPath();
					$this->m_aCanOverrideSettings[$sId] = false;
				} else {
					$this->m_sEncryptionKey = $value;
				}
			} elseif (!$bCore || ($current !== static::CastSettingValue($sId, $this->m_aSettings[$sId]['type'], $this->m_aSettings[$sId]['default']))) {
				$this->aShadowedSensitiveKeys[] = $sId;
				$this->aShadowedSensitiveValues[$sId] = $current;
			}
		}
		sort($this->aShadowedSensitiveKeys);

		return $aReplaced;
	}

	/** @since 3.2.5 N°10293 */
	public function GetSensitiveConfigStore(): ?SensitiveConfigStore
	{
		return $this->oSensitiveStore;
	}

	/** @since 3.2.5 N°10293 */
	public function DoesSensitiveStoreExist(): bool
	{
		return $this->bSensitiveStoreExists;
	}

	/**
	 * @return string[] keys of $m_aSettings flagged as sensitive in the code
	 * @since 3.2.5 N°10293
	 */
	public function GetCoreSensitiveKeys(): array
	{
		return array_keys(array_filter($this->m_aSettings, fn ($aInfo) => !empty($aInfo['sensitive'])));
	}

	/**
	 * Settings declared as sensitive by the installed modules, as "<module>.<setting>"
	 * (see {@see SensitiveParameters::MODULE_DECLARATION_KEY}).
	 * The setup discovers them from the modules ({@see UpdateIncludes()}) and records them in data/sensitive.parameters.env,
	 * which is where the other instances (the application, the command line tool) read them.
	 *
	 * @param string|null $sLocalFile classification overrides file next to which the recorded list is read, null for the default one
	 *
	 * @return string[]
	 * @since 3.2.5 N°10293
	 */
	public function GetModuleSensitiveKeys(?string $sLocalFile = null): array
	{
		if ($this->aModuleSensitiveKeys !== null) {
			return $this->aModuleSensitiveKeys;
		}

		$aRecorded = SensitiveParameters::ReadMaterializedBaseline(SensitiveParameters::GetMaterializedFilePathFor($sLocalFile)) ?? [];

		return array_values(array_filter(
			$aRecorded,
			fn (string $sId): bool => str_contains($sId, '.') && !$this->IsProperty($sId)
		));
	}

	/**
	 * @param string|null $sLocalFile see {@see GetModuleSensitiveKeys()}
	 *
	 * @return string[] settings classified as sensitive by the code, core and modules, before the overrides of the system administrator
	 * @since 3.2.5 N°10293
	 */
	public function GetSensitiveBaselineKeys(?string $sLocalFile = null): array
	{
		return array_values(array_unique(array_merge($this->GetCoreSensitiveKeys(), $this->GetModuleSensitiveKeys($sLocalFile))));
	}

	/**
	 * @param string|null $sLocalFile classification overrides file, null for the default one
	 *
	 * @return \Combodo\iTop\Core\Config\Sensitive\SensitiveParameters classification of this configuration, including the settings declared by the modules
	 * @since 3.2.5 N°10293
	 */
	public function LoadSensitiveParameters(?string $sLocalFile = null): SensitiveParameters
	{
		return SensitiveParameters::FromLocalFile($this->GetSensitiveBaselineKeys($sLocalFile), $sLocalFile);
	}

	/**
	 * Record the settings declared as sensitive by the installed modules.
	 * A newly declared setting that is already defined in this configuration is not in the sensitive configuration file yet:
	 * it is read from the configuration, as the ones that the setup could not move (see {@see GetSensitiveKeysReadFromConfigFile()}).
	 *
	 * @param string[] $aKeys identifiers "<module>.<setting>", possibly followed by keys inside the value (see {@see SensitiveId})
	 *
	 * @since 3.2.5 N°10293
	 */
	public function SetModuleSensitiveKeys(array $aKeys): void
	{
		$aPreviousKeys = $this->GetModuleSensitiveKeys($this->oSensitiveStore?->GetLocalFilePath());
		$this->aModuleSensitiveKeys = array_values(array_unique($aKeys));
		if (!$this->bSensitiveStoreExists) {
			return;
		}

		$this->oSensitiveParameters = $this->LoadSensitiveParameters($this->oSensitiveStore->GetLocalFilePath());
		$aNewKeys = array_filter(array_diff($this->aModuleSensitiveKeys, $aPreviousKeys), fn (string $sId): bool => in_array($sId, $this->oSensitiveParameters->GetEffective(), true));
		foreach (SensitiveId::Expand($aNewKeys, $this->m_aModuleSettings) as $sId) {
			$aKind = $this->GetSensitiveIdKind($sId);
			if (($aKind[0] !== 'module') || in_array($sId, $this->aShadowedSensitiveKeys, true) || !static::HasSensitiveModuleValue($this->m_aModuleSettings, $aKind)) {
				continue;
			}
			$this->aShadowedSensitiveValues[$sId] = static::GetSensitiveModuleValue($this->m_aModuleSettings, $aKind);
			$this->aShadowedSensitiveKeys[] = $sId;
			if ($this->oSensitiveStore->Has($sId)) {
				static::SetSensitiveModuleValue($this->m_aModuleSettings, $aKind, $this->oSensitiveStore->Get($sId));
			}
		}
		sort($this->aShadowedSensitiveKeys);
	}

	/**
	 * @param string $sId core key, legacy key or "<module>.<property>", possibly followed by keys inside the value (see {@see SensitiveId})
	 *
	 * @return bool true if the store exists and the parameter belongs to the effective sensitive set, directly or as a key inside the value
	 *   of a parameter of the set
	 * @since 3.2.5 N°10293
	 */
	public function IsSensitive(string $sId): bool
	{
		return $this->bSensitiveStoreExists && $this->oSensitiveParameters->IsSensitive($sId);
	}

	/**
	 * @return string[] effective sensitive set (names only), empty when the store does not exist. An identifier with a wildcard key
	 *   ("<module>.<setting>[*][key]") designates every matching key: see {@see SensitiveId}
	 * @since 3.2.5 N°10293
	 */
	public function GetSensitiveKeys(): array
	{
		return $this->bSensitiveStoreExists ? $this->oSensitiveParameters->GetEffective() : [];
	}

	/** @since 3.2.5 N°10293 */
	public function GetSensitiveParameters(): ?SensitiveParameters
	{
		return $this->oSensitiveParameters;
	}

	/**
	 * @return string[] sensitive keys present in the loaded config file (ignored when the sensitive store has them)
	 * @since 3.2.5 N°10293
	 */
	public function GetShadowedSensitiveKeys(): array
	{
		return $this->aShadowedSensitiveKeys;
	}

	/**
	 * Keep sensitive keys that are still in the loaded config file when {@see RenderFileContent()} / {@see WriteToFile()}
	 * rewrites it, so that no value is lost before the system administrator moved them to the sensitive store.
	 * Only keys that were really present in the loaded file can be kept.
	 *
	 * @param string[] $aKeys
	 *
	 * @since 3.2.5 N°10293
	 */
	public function PreserveShadowedSensitiveKeys(array $aKeys): void
	{
		$this->aPreservedSensitiveKeys = array_values(array_intersect($aKeys, $this->aShadowedSensitiveKeys));
	}

	/**
	 * @return string[] sensitive keys absent from the sensitive store and still read from the loaded config file
	 * @since 3.2.5 N°10293
	 */
	public function GetSensitiveKeysReadFromConfigFile(): array
	{
		if (!$this->bSensitiveStoreExists) {
			return [];
		}

		return array_values(array_filter(
			$this->aShadowedSensitiveKeys,
			fn (string $sId): bool => !$this->oSensitiveStore->Has($sId)
		));
	}

	/**
	 * @return string[] names of declassified parameters still present in the sensitive store
	 * @since 3.2.5 N°10293
	 */
	public function GetDeclassifiedKeysInSensitiveStore(): array
	{
		if (!$this->bSensitiveStoreExists) {
			return [];
		}
		$aRemoved = $this->oSensitiveParameters->GetRemoved();
		$aKeys = $this->oSensitiveStore->GetKeys();
		sort($aKeys);

		return array_values(array_filter(
			$aKeys,
			function (string $sId) use ($aRemoved): bool {
				if ($this->oSensitiveParameters->IsSensitive($sId)) {
					return false;
				}
				foreach ($aRemoved as $sRemoved) {
					if (SensitiveId::Covers($sRemoved, $sId)) {
						return true;
					}
				}

				return false;
			}
		));
	}

	/**
	 * Parameters classified as sensitive through the .local file ("+" lines) but set neither in the sensitive store
	 * nor in the loaded config file (those are reported by {@see GetShadowedSensitiveKeys()}): their default value is used
	 *
	 * @return string[] names of the parameters (never values)
	 * @since 3.2.5 N°10293
	 */
	public function GetAddedSensitiveKeysMissingFromStore(): array
	{
		if (!$this->bSensitiveStoreExists) {
			return [];
		}

		$aSetKeys = array_merge($this->oSensitiveStore->GetKeys(), $this->aShadowedSensitiveKeys);

		return array_values(array_filter(
			array_intersect($this->oSensitiveParameters->GetAdded(), $this->oSensitiveParameters->GetEffective()),
			function (string $sId) use ($aSetKeys): bool {
				// Set if the parameter itself, one of its keys (or of the keys matching its wildcards) or its parent is set
				foreach ($aSetKeys as $sSetId) {
					if (SensitiveId::Covers($sId, $sSetId) || SensitiveId::Covers($sSetId, $sId)) {
						return false;
					}
				}

				return true;
			}
		));
	}

	/**
	 * Values to write to a new sensitive store, so that the sensitive parameters leave the config file (N°10293).
	 *
	 * Placeholders written in the config file (%env()%, %server()%) are kept unevaluated, so that no secret held by the
	 * environment ends up in the store. Parameters without any value are skipped (they keep their default).
	 *
	 * @param string[] $aIds sensitive identifiers (core, legacy or "<module>.<property>", possibly with keys inside the value and wildcards,
	 *   which are expanded on the module settings of this configuration)
	 *
	 * @return array<string, mixed> concrete identifier => value
	 * @throws \ConfigException if a value is computed by a PHP expression in the config file: it cannot be moved without evaluating it
	 * @since 3.2.5 N°10293
	 */
	public function GetSensitiveValuesForStore(array $aIds): array
	{
		$sConfig = ($this->m_sFile !== null && is_file($this->m_sFile)) ? file_get_contents($this->m_sFile) : null;
		$oParser = new iTopConfigParser($sConfig === false ? null : $sConfig);

		$aValues = [];
		foreach (SensitiveId::Expand($aIds, $this->m_aModuleSettings) as $sId) {
			$aKind = $this->GetSensitiveIdKind($sId);
			switch ($aKind[0]) {
				case 'core':
					$value = $this->m_aSettings[$sId]['value'];
					$aParserValue = $oParser->GetVarValue('MySettings', $sId);
					if ($aParserValue['found']) {
						$rawValue = static::ParseLiteralExpression($sId, $aParserValue['value']);
						if (!empty($this->m_aCanOverrideSettings[$sId])) {
							// Value of the config file: keep its placeholders (trimmed, as in Load())
							$value = is_string($rawValue) ? trim($rawValue) : $rawValue;
						}
					}
					break;

				case 'legacy':
					$aParserValue = $oParser->GetVarValue('MySettings', $sId);
					if ($aParserValue['found']) {
						static::ParseLiteralExpression($sId, $aParserValue['value']);
					}
					$value = $this->m_sEncryptionKey;
					break;

				case 'module':
					[, , $sProperty] = $aKind;
					if (!static::HasSensitiveModuleValue($this->m_aModuleSettings, $aKind)) {
						continue 2;
					}
					// The parser indexes module settings by property name only: checking that the expression is a literal is enough
					$aParserValue = $oParser->GetVarValue('MyModuleSettings', $sProperty);
					if ($aParserValue['found']) {
						static::ParseLiteralExpression($sId, $aParserValue['value']);
					}
					$value = static::GetSensitiveModuleValue($this->m_aModuleSettings, $aKind);
					break;

				default:
					continue 2;
			}
			if ($value !== null) {
				$aValues[$sId] = $value;
			}
		}

		return $aValues;
	}

	/**
	 * @param string $sId parameter, for the error message
	 * @param string $sExpression PHP expression read from the config file
	 *
	 * @return mixed value of the expression
	 * @throws \ConfigException if the expression is not made of literals only
	 */
	private static function ParseLiteralExpression(string $sId, string $sExpression)
	{
		try {
			$aStatements = (new \PhpParser\ParserFactory())->create(\PhpParser\ParserFactory::PREFER_PHP7)->parse('<?php return '.$sExpression.';');

			// Constant expressions only: nothing is executed (no function call, no variable, no unknown constant)
			return (new \PhpParser\ConstExprEvaluator())->evaluateDirectly($aStatements[0]->expr);
		} catch (\Throwable $e) {
			throw new ConfigException('This parameter is computed in the configuration file and cannot be moved to the sensitive configuration file', ['key' => $sId]);
		}
	}

	private function IsSensitiveGuarded(string $sId): bool
	{
		return $this->bSensitiveGuardEnabled && $this->IsSensitive($sId);
	}

	protected function Verify()
	{
		// Files are verified later on, just before using them -see MetaModel::Plugin()
		// (we have their final path at that point)
	}

	/**
	 * @see \MetaModel::GetModuleParameter()
	 *
	 * @param string $sProperty
	 * @param mixed $defaultvalue
	 *
	 * @param string $sModule
	 *
	 * @return mixed|null if present, value defined in the configuration file, if not module parameter from XML
	 */
	public function GetModuleSetting($sModule, $sProperty, $defaultvalue = null)
	{
		if (isset($this->m_aModuleSettings[$sModule][$sProperty])) {
			return $this->m_aModuleSettings[$sModule][$sProperty];
		}

		// Fall back to the predefined XML parameter, if any
		return $this->GetModuleParameter($sModule, $sProperty, $defaultvalue);
	}

	/**
	 * @see \MetaModel::GetModuleSetting() to get from the configuration file first
	 *
	 * @param string $sProperty
	 * @param mixed $defaultvalue
	 *
	 * @param string $sModule
	 *
	 * @return mixed|null parameter value defined in the XML
	 * @link https://www.itophub.io/wiki/page?id=latest%3Acustomization%3Axml_reference#modules_parameters
	 */
	public function GetModuleParameter($sModule, $sProperty, $defaultvalue = null)
	{
		$ret = $defaultvalue;
		if (class_exists('ModulesXMLParameters')) {
			$aAllParams = ModulesXMLParameters::GetData($sModule);
			if (array_key_exists($sProperty, $aAllParams)) {
				$ret = $aAllParams[$sProperty];
			}
		}

		return $ret;
	}

	/**
	 * @throws \ConfigException if the setting, or a key inside its value, is managed in the sensitive configuration file and the value differs
	 * @since 3.2.5 N°10293 sensitive parameters, including keys inside the value
	 */
	public function SetModuleSetting($sModule, $sProperty, $value)
	{
		$sId = $sModule.'.'.$sProperty;
		if ($this->IsSensitiveGuarded($sId)) {
			if ($value !== $this->GetSensitiveEffectiveValue($sId)) {
				throw new ConfigException('This parameter is managed in the sensitive configuration file and cannot be modified here', ['key' => $sId]);
			}
			return;
		}
		if ($this->bSensitiveGuardEnabled) {
			// Keys inside the value managed in the sensitive configuration file: a given key must have its managed value, a missing one keeps it
			foreach ($this->GetSensitiveKeysInsideSetting($sId, $value) as $sKeyId) {
				$aPath = SensitiveId::Split($sKeyId)[1];
				$managedValue = $this->GetSensitiveEffectiveValue($sKeyId);
				if (SensitiveId::HasIn($value, $aPath)) {
					if (SensitiveId::GetIn($value, $aPath) !== $managedValue) {
						throw new ConfigException('This parameter is managed in the sensitive configuration file and cannot be modified here', ['key' => $sKeyId]);
					}
				} elseif ($managedValue !== null) {
					SensitiveId::SetIn($value, $aPath, $managedValue);
				}
			}
		}
		$this->m_aModuleSettings[$sModule][$sProperty] = $value;
	}

	public function GetAddons()
	{
		return $this->m_aAddons;
	}

	public function SetAddons($aAddons)
	{
		$this->m_aAddons = $aAddons;
	}

	public function GetLogGlobal()
	{
		return $this->m_bLogGlobal;
	}

	public function GetLogNotification()
	{
		return $this->m_bLogNotification;
	}

	public function GetLogIssue()
	{
		return $this->m_bLogIssue;
	}

	public function GetLogWebService()
	{
		return $this->m_bLogWebService;
	}

	public function GetLogQueries()
	{
		return false;
	}

	public function GetQueryCacheEnabled()
	{
		return $this->m_bQueryCacheEnabled;
	}

	public function GetMinDisplayLimit()
	{
		return $this->m_iMinDisplayLimit;
	}

	public function GetMaxDisplayLimit()
	{
		return $this->m_iMaxDisplayLimit;
	}

	public function GetStandardReloadInterval()
	{
		return $this->m_iStandardReloadInterval;
	}

	public function GetFastReloadInterval()
	{
		return $this->m_iFastReloadInterval;
	}

	public function GetSecureConnectionRequired()
	{
		return $this->m_bSecureConnectionRequired;
	}

	public function GetDefaultLanguage()
	{
		return $this->m_sDefaultLanguage;
	}

	public function GetEncryptionKey()
	{
		return $this->m_sEncryptionKey;
	}

	public function GetAppSecret()
	{
		return $this->m_sAppSecret;
	}

	public function GetEncryptionLibrary()
	{
		return $this->m_sEncryptionLibrary;
	}

	public function GetAllowedLoginTypes()
	{
		return explode('|', $this->m_sAllowedLoginTypes);
	}

	/**
	 * @return bool|mixed
	 * @since 3.2.3 return the parsed value instead of an unsecured variable name
	 */
	public function GetExternalAuthenticationVariable()
	{
		$sExpression = $this->Get('ext_auth_variable');
		$aParsed = $this->ParseExternalAuthVariableExpression($sExpression);
		if ($aParsed === null) {
			return false;
		}

		$sKey = $aParsed['key'];
		switch ($aParsed['type']) {
			case 'server':
				return $_SERVER[$sKey] ?? false;
			case 'cookie':
				return $_COOKIE[$sKey] ?? false;
			case 'request':
				return $_REQUEST[$sKey] ?? false;
			case 'header':
				if (!function_exists('getallheaders')) {
					return false;
				}
				$aHeaders = getallheaders();
				if (!is_array($aHeaders)) {
					return false;
				}
				return $aHeaders[$sKey] ?? false;
		}
		return false;
	}

	/**
	 * @param $sExpression
	 * @return array|null
	 */
	private function ParseExternalAuthVariableExpression($sExpression)
	{
		// If it's a configuration parameter it's probably already trimmed, but just in case
		$sExpression = trim((string) $sExpression);
		if ($sExpression === '') {
			return null;
		}

		// Match $_SERVER/$_COOKIE/$_REQUEST['key'] with optional whitespace and single/double quotes.
		if (preg_match('/^\$_(SERVER|COOKIE|REQUEST)\s*\[\s*(["\'])\s*([^"\']+)\2\s*\]\s*$/', $sExpression, $aMatches) === 1) {
			$sContext = strtoupper($aMatches[1]);
			$sKey = $aMatches[3];
			return [
				'type' => strtolower($sContext),
				'key' => $sKey,
				'normalized' => '$_'.$sContext.'[\''.$sKey.'\']',
			];
		}

		// Match getallheaders()['Header-Name'] in a case-insensitive way.
		if (preg_match('/^getallheaders\(\)\s*\[\s*(["\'])\s*([^"\']+)\1\s*\]\s*$/i', $sExpression, $aMatches) === 1) {
			$sKey = $aMatches[2];
			return [
				'type' => 'header',
				'key' => $sKey,
				'normalized' => 'getallheaders()[\''.$sKey.'\']',
			];
		}

		return null;
	}

	public function GetCSVImportCharsets()
	{
		return $this->m_aCharsets;
	}

	public function GetPasswordHashAlgo()
	{
		return $this->m_iPasswordHashAlgo;
	}

	/**
	 * @param $iPasswordHashAlgo
	 */
	public function SetPasswordHashAlgo($iPasswordHashAlgo)
	{
		$this->m_iPasswordHashAlgo = $iPasswordHashAlgo;
	}

	public function SetLogGlobal($iLogGlobal)
	{
		$this->m_iLogGlobal = $iLogGlobal;
	}

	public function SetLogNotification($iLogNotification)
	{
		$this->m_iLogNotification = $iLogNotification;
	}

	public function SetLogIssue($iLogIssue)
	{
		$this->m_iLogIssue = $iLogIssue;
	}

	public function SetLogWebService($iLogWebService)
	{
		$this->m_iLogWebService = $iLogWebService;
	}

	public function SetMinDisplayLimit($iMinDisplayLimit)
	{
		$this->m_iMinDisplayLimit = $iMinDisplayLimit;
	}

	public function SetMaxDisplayLimit($iMaxDisplayLimit)
	{
		$this->m_iMaxDisplayLimit = $iMaxDisplayLimit;
	}

	public function SetStandardReloadInterval($iStandardReloadInterval)
	{
		$this->m_iStandardReloadInterval = $iStandardReloadInterval;
	}

	public function SetFastReloadInterval($iFastReloadInterval)
	{
		$this->m_iFastReloadInterval = $iFastReloadInterval;
	}

	public function SetSecureConnectionRequired($bSecureConnectionRequired)
	{
		$this->m_bSecureConnectionRequired = $bSecureConnectionRequired;
	}

	public function SetDefaultLanguage($sLanguageCode)
	{
		$this->m_sDefaultLanguage = $sLanguageCode;
	}

	public function SetAllowedLoginTypes($aAllowedLoginTypes)
	{
		$this->m_sAllowedLoginTypes = implode('|', $aAllowedLoginTypes);
	}

	/**
	 * @since 2.7.11 N°7085
	 * Add login mode if not configured already
	 * @param string $sLoginMode
	 *
	 * @return void
	 */
	public function AddAllowedLoginTypes($sLoginMode)
	{
		$aAllowedLoginTypes = $this->GetAllowedLoginTypes();
		if (in_array($sLoginMode, $aAllowedLoginTypes)) {
			return;
		}

		$aAllowedLoginTypes[] = $sLoginMode;
		$this->SetAllowedLoginTypes($aAllowedLoginTypes);
	}

	public function SetExternalAuthenticationVariable($sExtAuthVariable)
	{
		$this->Set('ext_auth_variable', $sExtAuthVariable);
	}

	/**
	 * @throws \ConfigException if the key is managed in the sensitive configuration file and differs
	 * @since 3.2.5 N°10293 sensitive parameters
	 */
	public function SetEncryptionKey($sKey)
	{
		if ($this->IsSensitiveGuarded('encryption_key')) {
			if ((string)$sKey !== $this->GetSensitiveEffectiveValue('encryption_key')) {
				throw new ConfigException('This parameter is managed in the sensitive configuration file and cannot be modified here', ['key' => 'encryption_key']);
			}
			return;
		}
		$this->m_sEncryptionKey = $sKey;
	}

	public function SetAppSecret($sKey)
	{
		$this->m_sAppSecret = $sKey;
	}

	public function SetCSVImportCharsets($aCharsets)
	{
		$this->m_aCharsets = $aCharsets;
	}

	public function AddCSVImportCharset($sIconvCode, $sDisplayName)
	{
		$this->m_aCharsets[$sIconvCode] = $sDisplayName;
	}

	public function GetLoadedFile()
	{
		if (is_null($this->m_sFile)) {
			return '';
		} else {
			return $this->m_sFile;
		}
	}

	/**
	 * Render the configuration as an associative array
	 *
	 * @return array
	 * @since 3.2.5 N°10293 the parameters managed in the sensitive configuration file are not part of the result
	 */
	public function ToArray()
	{
		$aSettings = [];
		foreach ($this->m_aSettings as $sPropCode => $aSettingInfo) {
			$aSettings[$sPropCode] = $aSettingInfo['value'];
		}
		$aSettings['log_global'] = $this->m_bLogGlobal;
		$aSettings['log_notification'] = $this->m_bLogNotification;
		$aSettings['log_issue'] = $this->m_bLogIssue;
		$aSettings['log_web_service'] = $this->m_bLogWebService;
		$aSettings['query_cache_enabled'] = $this->m_bQueryCacheEnabled;
		$aSettings['min_display_limit'] = $this->m_iMinDisplayLimit;
		$aSettings['max_display_limit'] = $this->m_iMaxDisplayLimit;
		$aSettings['standard_reload_interval'] = $this->m_iStandardReloadInterval;
		$aSettings['fast_reload_interval'] = $this->m_iFastReloadInterval;
		$aSettings['secure_connection_required'] = $this->m_bSecureConnectionRequired;
		$aSettings['default_language'] = $this->m_sDefaultLanguage;
		$aSettings['allowed_login_types'] = $this->m_sAllowedLoginTypes;
		$aSettings['encryption_key'] = $this->m_sEncryptionKey;
		$aSettings['encryption_library'] = $this->m_sEncryptionLibrary;
		$aSettings['csv_import_charsets'] = $this->m_aCharsets;
		$aSettings['password_hash_algo'] = $this->m_iPasswordHashAlgo;
		$aSettings['application.secret'] = $this->m_sAppSecret;

		// N°10293: never export sensitive values
		$aModuleSettings = $this->m_aModuleSettings;
		foreach ($this->GetConcreteSensitiveKeys($this->m_aModuleSettings, $this->aShadowedSensitiveKeys) as $sId) {
			$aKind = $this->GetSensitiveIdKind($sId);
			if ($aKind[0] === 'module') {
				static::UnsetSensitiveModuleValue($aModuleSettings, $aKind);
			} elseif ($aKind[0] !== 'unknown') {
				unset($aSettings[$sId]);
			}
		}
		foreach ($aModuleSettings as $sModule => $aProperties) {
			foreach ($aProperties as $sProperty => $value) {
				$aSettings['module_settings'][$sModule][$sProperty] = $value;
			}
		}
		foreach ($this->m_aAddons as $sKey => $sFile) {
			$aSettings['addon_list'][] = $sFile;
		}

		return $aSettings;
	}

	/**
	 * Write the configuration to a file (php format) that can be reloaded later
	 * By default write to the same file that was specified when constructing the object
	 *
	 * @since 3.2.3-2 3.2.4 3.3.0 N°9728
	 * @since 3.2.5 N°10293 the parameters managed in the sensitive configuration file are not written
	 *
	 * @param string $sFileName string Name of the file to write to (emtpy to write to the same file)
	 *
	 * @return bool True otherwise throws an Exception
	 *
	 * @throws \ConfigException
	 */
	public function WriteToFile($sFileName = '')
	{
		if (empty($sFileName)) {
			$sFileName = $this->m_sFile;
		}
		$sContent = $this->RenderFileContent();

		$hFile = @fopen($sFileName, 'w');
		if ($hFile !== false) {
			fwrite($hFile, $sContent);
			$bReturn = fclose($hFile);

			utils::SetConfig($this);

			return $bReturn;
		} else {
			throw new ConfigException("Could not write to configuration file", ['file' => $sFileName]);
		}
	}

	/**
	 * Render the content of the configuration file (php format), without any side effect.
	 * Sensitive parameters (N°10293) are never part of the output.
	 *
	 * @throws \ConfigException
	 * @since 3.2.5 N°10293
	 */
	public function RenderFileContent(): string
	{
		$oHandle = null;
		$sConfig = null;
		if ($this->m_sFile !== null && is_file($this->m_sFile)) {
			$oHandle = fopen($this->m_sFile, 'r');
			$index = 0;
			while (!flock($oHandle, LOCK_SH)) {
				if ($index > 50) {
					throw new ConfigException("Could not read to configuration file", ['file' => $this->m_sFile]);
				}
				usleep(100000);
				$index++;
			}
			$sConfig = file_get_contents($this->m_sFile);
		}
		$this->oItopConfigParser = new iTopConfigParser($sConfig);
		if ($oHandle !== null) {
			flock($oHandle, LOCK_UN);
		}

		$sOut = '';
		$sOut .= "<?php\n";
		$sOut .= "\n/**\n";
		$sOut .= " *\n";
		$sOut .= " * Configuration file, generated by the ".ITOP_APPLICATION." configuration wizard\n";
		$sOut .= " *\n";
		$sOut .= " * The file is used in MetaModel::LoadConfig() which does all the necessary initialization job\n";
		$sOut .= " *\n";
		$sOut .= " */\n";

		$aConfigSettings = $this->m_aSettings;

		// Old fashioned boolean settings
		$aBoolValues = [
			'log_global' => $this->m_bLogGlobal,
			'log_notification' => $this->m_bLogNotification,
			'log_issue' => $this->m_bLogIssue,
			'log_web_service' => $this->m_bLogWebService,
			'secure_connection_required' => $this->m_bSecureConnectionRequired,
		];
		foreach ($aBoolValues as $sKey => $bValue) {
			$aConfigSettings[$sKey] = [
				'show_in_conf_sample' => true,
				'type' => 'bool',
				'value' => $bValue,
			];
		}

		// Old fashioned integer settings
		$aIntValues = [
			'fast_reload_interval'     => $this->m_iFastReloadInterval,
			'max_display_limit'        => $this->m_iMaxDisplayLimit,
			'min_display_limit'        => $this->m_iMinDisplayLimit,
			'standard_reload_interval' => $this->m_iStandardReloadInterval,
		];
		foreach ($aIntValues as $sKey => $iValue) {
			$aConfigSettings[$sKey] = [
				'show_in_conf_sample' => true,
				'type' => 'integer',
				'value' => $iValue,
			];
		}

		// Old fashioned remaining values
		$aOtherValues = [
			'default_language' => $this->m_sDefaultLanguage,
			'allowed_login_types' => $this->m_sAllowedLoginTypes,
			'encryption_key' => $this->m_sEncryptionKey,
			'encryption_library' => $this->m_sEncryptionLibrary,
			'csv_import_charsets' => $this->m_aCharsets,
			'password_hash_algo' => $this->m_iPasswordHashAlgo,
			'application.secret' => $this->m_sAppSecret,
		];
		foreach ($aOtherValues as $sKey => $value) {
			$aConfigSettings[$sKey] = [
				'show_in_conf_sample' => true,
				'type' => is_string($value) ? 'string' : 'mixed',
				'value' => $value,
			];
		}

		// N°10293: sensitive values are never written to the config file
		$aModuleSettings = $this->m_aModuleSettings;
		// Sensitive values still in the config file, kept on request (they are not in the sensitive store yet)
		$aKeptModuleKinds = [];
		// Settings whose value is not the one of the loaded file anymore, as keys have been removed from it: the text of the file cannot be reused
		$aChangedModuleSettings = [];
		foreach ($this->GetConcreteSensitiveKeys($this->m_aModuleSettings, $this->aShadowedSensitiveKeys) as $sId) {
			$aKind = $this->GetSensitiveIdKind($sId);
			$bKept = in_array($sId, $this->aPreservedSensitiveKeys, true);
			if ($aKind[0] === 'module') {
				static::UnsetSensitiveModuleValue($aModuleSettings, $aKind);
				if ($bKept) {
					$aKeptModuleKinds[$sId] = $aKind;
				}
				if ($aKind[3] !== []) {
					$aChangedModuleSettings[$aKind[1]][$aKind[2]] = true;
				}
				continue;
			}
			if ($bKept && in_array($aKind[0], ['core', 'legacy'], true)) {
				// Written like any other parameter, with its description
				$aConfigSettings[$sId]['value'] = $this->aShadowedSensitiveValues[$sId];
				$aConfigSettings[$sId]['show_in_conf_sample'] = true;
				continue;
			}
			if ($aKind[0] === 'core') {
				$value = $this->m_aSettings[$sId]['value'];
				$expected = static::CastSettingValue($sId, $this->m_aSettings[$sId]['type'], $this->GetSensitiveEffectiveValue($sId));
				$bDiverges = static::CastSettingValue($sId, $this->m_aSettings[$sId]['type'], $value) !== $expected;
			} elseif ($aKind[0] === 'legacy') {
				$bDiverges = (string)$this->m_sEncryptionKey !== $this->GetSensitiveEffectiveValue($sId);
			} else {
				continue;
			}
			if ($bDiverges) {
				throw new ConfigException('This parameter is managed in the sensitive configuration file and cannot be modified here', ['key' => $sId]);
			}
			unset($aConfigSettings[$sId]);
		}

		ksort($aConfigSettings);
		$sOut .= "\$MySettings = array(\n";
		foreach ($aConfigSettings as $sPropCode => $aSettingInfo) {
			// Write all values that are either always visible or present in the cloned config file
			if ($aSettingInfo['show_in_conf_sample'] || (!empty($aSettingInfo['source_of_value']) && ($aSettingInfo['source_of_value'] != 'unknown'))) {
				if (isset($this->m_aCanOverrideSettings[$sPropCode]) && $this->m_aCanOverrideSettings[$sPropCode]) {
					$aParserValue = $this->oItopConfigParser->GetVarValue('MySettings', $sPropCode);
				} else {
					$aParserValue = null;
				}
				$sOut .= "\n".static::RenderSettingEntry($sPropCode, $aSettingInfo, $aParserValue);
			}
		}
		$sOut .= ");\n";

		$sOut .= "\n";
		$sOut .= "/**\n *\n * Modules specific settings\n *\n */\n";
		$sOut .= "\$MyModuleSettings = array(\n";
		foreach ($aKeptModuleKinds as $sId => $aKind) {
			static::SetSensitiveModuleValue($aModuleSettings, $aKind, $this->aShadowedSensitiveValues[$sId]);
		}
		foreach ($aModuleSettings as $sModule => $aProperties) {
			$sOut .= "\t".var_export((string) $sModule, true)." => array (\n";
			foreach ($aProperties as $sProperty => $value) {
				$aParserValue = isset($aChangedModuleSettings[$sModule][$sProperty]) ? null : $this->oItopConfigParser->GetVarValue('MyModuleSettings', $sProperty);
				$sNiceExport = self::PrettyVarExport($aParserValue, $value, "\t\t");
				$sOut .= "\t\t".var_export((string) $sProperty, true)." => $sNiceExport,\n";
			}
			$sOut .= "\t),\n";
		}
		$sOut .= ");\n";

		$sOut .= "\n/**\n";
		$sOut .= " *\n";
		$sOut .= " * Data model modules to be loaded. Names are specified as relative paths\n";
		$sOut .= " *\n";
		$sOut .= " */\n";
		$sOut .= "\$MyModules = array(\n";
		$aParserValue = $this->oItopConfigParser->GetVarValue('MyModules', 'addons');
		if ($aParserValue['found']) {
			$sOut .= "\t'addons' => {$aParserValue['value']},\n";
		} else {
			$sOut .= "\t'addons' => array (\n";
			foreach ($this->m_aAddons as $sKey => $sFile) {
				$sOut .= "\t\t".var_export((string) $sKey, true).' => '.var_export($sFile, true).",\n";
			}
			$sOut .= "\t),\n";
		}
		$sOut .= ");\n";
		$sOut .= '?'.'>'; // Avoid perturbing the syntax highlighting !

		return $sOut;
	}

	/**
	 * Render a parameter of the \$MySettings array like the configuration file does: description and default value as comments, then the value
	 *
	 * @param string|int $sPropCode a numeric key is an integer in the settings array
	 * @param array $aSettingInfo setting definition, with at least the 'value' key
	 * @param array|null $aParserValue original text of the value in the configuration file, if it must be kept
	 *
	 * @since 3.2.5 N°10293
	 */
	protected static function RenderSettingEntry($sPropCode, array $aSettingInfo, ?array $aParserValue = null): string
	{
		$sOut = '';
		if (isset($aSettingInfo['description'])) {
			$sOut .= "\t// $sPropCode: {$aSettingInfo['description']}\n";
		}
		if (isset($aSettingInfo['default'])) {
			$sComment = self::PrettyVarExport(null, $aSettingInfo['default'], "\t//\t\t", true);
			$sOut .= "\t//\tdefault: {$sComment}\n";
		}
		$sSeenAs = self::PrettyVarExport($aParserValue, $aSettingInfo['value'], "\t");
		$sOut .= "\t".var_export((string) $sPropCode, true)." => $sSeenAs,\n";

		return $sOut;
	}

	/**
	 * Render a parameter to add to the \$MySettings array of the configuration file, formatted as the setup does
	 *
	 * @param string $sPropCode
	 * @param mixed $value
	 * @param string|null $sModule module name for a parameter of \$MyModuleSettings, null for \$MySettings
	 *
	 * @return string comments and entry, indented and ending with a line break
	 * @since 3.2.5 N°10293
	 */
	public function RenderParameterForFile(string $sPropCode, mixed $value, ?string $sModule = null): string
	{
		if ($sModule !== null) {
			return "\t\t".var_export($sPropCode, true)." => ".static::PrettyVarExport(null, $value, "\t\t").",\n";
		}
		$aSettingInfo = $this->m_aSettings[$sPropCode] ?? [];
		$aSettingInfo['value'] = $value;

		return static::RenderSettingEntry($sPropCode, $aSettingInfo);
	}

	/**
	 * Helper function to initialize a configuration from the page arguments
	 *
	 * @see \Parameters::GetParamForConfigArray() to get aParamValues from {@see Parameters} object hierarchy in setup
	 * @see \WizardController::GetParamForConfigArray() to get aParamValues from {@see \WizardController} object hierarchy in setup
	 *
	 * @param array $aParamValues
	 * @param ?string $sModulesDir
	 * @param bool $bPreserveModuleSettings
	 *
	 * @return void The current object is modified directly
	 *
	 * @throws \Exception
	 * @throws \CoreException
	 */
	public function UpdateFromParams($aParamValues, $sModulesDir = null, $bPreserveModuleSettings = false)
	{
		if (isset($aParamValues['application_path'])) {
			$this->Set('app_root_url', $aParamValues['application_path']);
		}
		if (isset($aParamValues['graphviz_path'])) {
			$this->Set('graphviz_path', $aParamValues['graphviz_path']);
		}
		if (isset($aParamValues['mode']) && isset($aParamValues['language'])) {
			if (($aParamValues['mode'] == 'install') || $this->GetDefaultLanguage() == '') {
				$this->SetDefaultLanguage($aParamValues['language']);
			}
		}
		if (isset($aParamValues['db_server'])) {
			$this->Set('db_host', $aParamValues['db_server']);
			$this->Set('db_user', $aParamValues['db_user']);
			$this->Set('db_pwd', $aParamValues['db_pwd']);
			$sDBName = $aParamValues['db_name'];
			if ($sDBName == '') {
				// Todo - obsolete after the transition to the new setup (2.0) is complete (WARNING: used by the designer)
				if (isset($aParamValues['new_db_name'])) {
					$sDBName = $aParamValues['new_db_name'];
				}
			}
			$this->Set('db_name', $sDBName);
			$this->Set('db_subname', $aParamValues['db_prefix']);

			$bDbTlsEnabled = (bool)$aParamValues['db_tls_enabled'];
			if ($bDbTlsEnabled) {
				$this->Set('db_tls.enabled', $bDbTlsEnabled, 'UpdateFromParams');
			} else {
				// disabled : we don't want parameter in the file
				$this->Set('db_tls.enabled', $bDbTlsEnabled, null);
			}
			$sDbTlsCa = $bDbTlsEnabled ? $aParamValues['db_tls_ca'] : null;
			if (isset($sDbTlsCa) && !empty($sDbTlsCa)) {
				$this->Set('db_tls.ca', $sDbTlsCa, 'UpdateFromParams');
			} else {
				// empty parameter : we don't want it in the file
				$this->Set('db_tls.ca', null, null);
			}
		}

		if (isset($aParamValues['selected_modules'])) {
			$aSelectedModules = explode(',', $aParamValues['selected_modules']);
		} else {
			$aSelectedModules = null;
		}
		$this->UpdateIncludes($sModulesDir, $aSelectedModules);

		if (isset($aParamValues['source_dir'])) {
			$this->Set('source_dir', $aParamValues['source_dir']);
		}
	}

	/**
	 * Helper function to rebuild the default configuration and the list of includes from a directory and a list of
	 * selected modules
	 *
	 * @param string $sModulesDir The relative path to the directory to scan for modules (typically the 'env-xxx'
	 *     directory resulting from the compilation). If null nothing will be done.
	 * @param array $aSelectedModules An array of selected modules' identifiers. If null all modules found will be
	 *     considered as installed
	 *
	 * @throws Exception
	 */
	public function UpdateIncludes($sModulesDir, $aSelectedModules = null)
	{
		if ($sModulesDir === null) {
			return;
		}

		// Initialize the arrays below with default values for the application...
		$oEmptyConfig = new Config('dummy_file', false); // Do NOT load any config file, just set the default values
		$aAddOns = $oEmptyConfig->GetAddOns();

		$aModules = ModuleDiscovery::GetAvailableModules([APPROOT.$sModulesDir]);
		$aModuleSensitiveKeys = [];
		foreach ($aModules as $sModuleId => $aModuleInfo) {
			list($sModuleName) = ModuleDiscovery::GetModuleName($sModuleId);
			if (is_null($aSelectedModules) || in_array($sModuleName, $aSelectedModules)) {
				$aModuleSensitiveKeys = array_merge($aModuleSensitiveKeys, SensitiveParameters::ExtractModuleDeclaredKeys($sModuleName, $aModuleInfo));
			}
		}
		$this->SetModuleSensitiveKeys($aModuleSensitiveKeys);

		foreach ($aModules as $sModuleId => $aModuleInfo) {
			list($sModuleName, $sModuleVersion) = ModuleDiscovery::GetModuleName($sModuleId);
			if (is_null($aSelectedModules) || in_array($sModuleName, $aSelectedModules)) {
				if (isset($aModuleInfo['settings'])) {
					list($sName, $sVersion) = ModuleDiscovery::GetModuleName($sModuleId);
					foreach ($aModuleInfo['settings'] as $sProperty => $value) {
						$sSettingId = $sName.'.'.$sProperty;
						if (isset($this->aModuleSettingsOnlyInStore[$sSettingId]) && is_array($value)) {
							// N°10293: only the sensitive keys of the setting are defined (in the sensitive configuration file), the other keys get their default value
							foreach ($this->GetSensitiveKeysInsideSetting($sSettingId, $value) as $sKeyId) {
								SensitiveId::UnsetIn($value, SensitiveId::Split($sKeyId)[1]);
							}
							$current = $this->m_aModuleSettings[$sName][$sProperty];
							foreach ($this->GetSensitiveKeysInsideSetting($sSettingId, $current) as $sKeyId) {
								$aPath = SensitiveId::Split($sKeyId)[1];
								if (SensitiveId::HasIn($current, $aPath)) {
									SensitiveId::SetIn($value, $aPath, SensitiveId::GetIn($current, $aPath));
								}
							}
							$this->m_aModuleSettings[$sName][$sProperty] = $value;
							unset($this->aModuleSettingsOnlyInStore[$sSettingId]);
						} elseif (isset($this->m_aModuleSettings[$sName][$sProperty]) || $this->IsSensitive($sSettingId)) {
							// Do nothing keep the original value (N°10293: sensitive values live in the sensitive store)
						} else {
							// N°10293: the default values of the sensitive keys inside the value are not used, as for the sensitive settings
							foreach ($this->GetSensitiveKeysInsideSetting($sSettingId, $value) as $sKeyId) {
								SensitiveId::UnsetIn($value, SensitiveId::Split($sKeyId)[1]);
							}
							$this->SetModuleSetting($sName, $sProperty, $value);
						}
					}
				}
				if (isset($aModuleInfo['installer'])) {
					$sModuleInstallerClass = $aModuleInfo['installer'];
					if (!class_exists($sModuleInstallerClass)) {
						throw new Exception("Wrong installer class: '$sModuleInstallerClass' is not a PHP class - Module: ".$aModuleInfo['label']);
					}
					if (!is_subclass_of($sModuleInstallerClass, 'ModuleInstallerAPI')) {
						throw new Exception("Wrong installer class: '$sModuleInstallerClass' is not derived from 'ModuleInstallerAPI' - Module: ".$aModuleInfo['label']);
					}
					$aCallSpec = [$sModuleInstallerClass, 'BeforeWritingConfig'];
					call_user_func_array($aCallSpec, [$this]);
				}
			}
		}
		$this->SetAddOns($aAddOns);
	}

	/**
	 * Helper: for an array of string, change the prefix when found
	 *
	 * @param array $aStrings
	 * @param string $sSearchPrefix
	 * @param string $sNewPrefix
	 */
	protected static function ChangePrefix(&$aStrings, $sSearchPrefix, $sNewPrefix)
	{
		foreach ($aStrings as &$sFile) {
			if (substr($sFile, 0, strlen($sSearchPrefix)) == $sSearchPrefix) {
				$sFile = $sNewPrefix.substr($sFile, strlen($sSearchPrefix));
			}
		}
	}

	/**
	 * Obsolete: kept only for backward compatibility of the Toolkit
	 * Quick and dirty way to clone a config file into another environment
	 *
	 * @param string $sSourceEnv
	 * @param string $sTargetEnv
	 */
	public function ChangeModulesPath($sSourceEnv, $sTargetEnv)
	{
		// Now does nothing since the includes are built into the environment itself
	}

	/**
	 * Pretty format a var_export'ed value so that (if possible) the identation is preserved on every line
	 *
	 * @param array $aParserValue
	 * @param mixed $value The value to export
	 * @param string $sIndentation The string to use to indent the text
	 * @param bool $bForceIndentation Forces the identation (enven if it breaks/changes an eval, for example to ouput a
	 *     value inside a comment)
	 *
	 * @return string The indented export string
	 */
	protected static function PrettyVarExport($aParserValue, $value, $sIndentation, $bForceIndentation = false)
	{
		if (is_array($aParserValue) && $aParserValue['found']) {
			return $aParserValue['value'];
		}

		$sExport = var_export($value, true);
		$sNiceExport = str_replace(["\r\n", "\n", "\r"], "\n".$sIndentation, trim($sExport));
		if (!$bForceIndentation) {
			/** @var array $aImported */
			$aImported = null;
			eval('$aImported='.$sNiceExport.';');
			// Check if adding the identations at the beginning of each line
			// did not modify the values (in case of a string containing a line break)
			if ($aImported != $value) {
				$sNiceExport = $sExport;
			}
		}

		return $sNiceExport;
	}

}

class ConfigPlaceholdersResolver
{
	/**
	 * @var null|array
	 */
	private $aEnv;
	/**
	 * @var null|array
	 */
	private $aServer;

	public function __construct($aEnv = null, $aServer = null)
	{
		$this->aEnv = $aEnv ?: $_ENV;
		$this->aServer = $aServer ?: $_SERVER;
	}

	public function Resolve($rawValue)
	{
		if (empty($this->aEnv['ITOP_CONFIG_PLACEHOLDERS']) && empty($this->aServer['ITOP_CONFIG_PLACEHOLDERS'])) {
			return $rawValue;
		}

		if (is_array($rawValue)) {
			$aResolvedRawValue = [];
			foreach ($rawValue as $key => $value) {
				$aResolvedRawValue[$key] = $this->Resolve($value);
			}

			return $aResolvedRawValue;
		}

		if (!is_string($rawValue)) {
			return $rawValue;
		}

		$sPattern = '/\%(env|server)\((\w+)\)(?:\?:(\w*))?\%/'; //3 capturing groups, ie `%env(HTTP_PORT)?:8080%` produce: `env` `HTTP_PORT` and `8080`.

		if (! preg_match_all($sPattern, $rawValue, $aMatchesCollection, PREG_SET_ORDER)) {
			return $rawValue;
		}

		$sValue = $rawValue;
		foreach ($aMatchesCollection as $aMatches) {
			$sWholeMask = $aMatches[0];
			$sSource = $aMatches[1];
			$sKey = $aMatches[2];
			$sDefault = isset($aMatches[3]) ? $aMatches[3] : null;

			$sReplacement = $this->Get($sSource, $sKey, $sDefault, $sWholeMask);

			$sValue = str_replace($sWholeMask, $sReplacement, $sValue);
		}

		return $sValue;
	}

	private function Get($sSourceName, $sKey, $sDefault, $sWholeMask)
	{
		if ('env' == $sSourceName) {
			$aSource = $this->aEnv;
		} elseif ('server' == $sSourceName) {
			$aSource = $this->aServer;
		} else {
			$sErrorMessage = sprintf('unsupported source name "%s" into "%s"', $sSourceName, $sWholeMask);
			IssueLog::Error($sErrorMessage, self::class, [$sSourceName, $sKey, $sDefault, $sWholeMask]);
			throw new ConfigException($sErrorMessage);
		}

		if (array_key_exists($sKey, $aSource)) {
			return $aSource[$sKey];
		}

		if (null !== $sDefault) {
			return $sDefault;
		}

		$sErrorMessage = sprintf('key "%s" not found into "%s" while expanding', $sSourceName, $sWholeMask);
		IssueLog::Error($sErrorMessage, self::class, [$sSourceName, $sKey, $sDefault, $sWholeMask]);
		throw new ConfigException($sErrorMessage);
	}
}
