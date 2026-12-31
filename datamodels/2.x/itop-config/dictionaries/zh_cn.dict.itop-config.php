<?php

/**
 * Localized data
 *
 * @copyright Copyright (C) 2010-2024 Combodo SAS
 * @license    https://opensource.org/licenses/AGPL-3.0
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
 * along with iTop. If not, see <http://www.gnu.org/licenses/>
 */

Dict::Add('ZH CN', 'Chinese', '简体中文', [

	'Menu:ConfigFileEditor' => '纯文本编辑器',
	'config-edit-title' => '配置文件编辑器',
	'config-edit-intro' => '编辑配置文件时请务必格外小心.',
	'config-apply' => '应用',
	'config-apply-title' => '应用 (Ctrl+S)',
	'config-cancel' => '重置',
	'config-saved' => '保存成功.',
	'config-confirm-cancel' => '您的修改将被丢弃.',
	'config-no-change' => '没有变化: 配置文件将保持不变.',
	'config-reverted' => '配置文件已恢复.',
	'config-parse-error' => '第%2$d行: %1$s.<br/>配置文件尚未更新.',
	'config-current-line' => '正在编辑第%1$s行',
	'config-saved-warning-db-password' => '保存成功, 但因为数据库密码中包含不支持的字符, 配置文件备份不会成功.',
	'config-error-transaction' => '错误: 无效的事务id. 配置<b>没有</b>被更新.',
	'config-error-file-changed' => '错误: 配置文件在您打开以后已被更改, 无法保存. 请刷新并再次保存.',
	'config-not-allowed-in-demo' => '抱歉, '.ITOP_APPLICATION_SHORT.'处于<b>演示模式</b>: 不能编辑配置文件.',
	'config-interactive-not-allowed' => ITOP_APPLICATION_SHORT.'交互式配置编辑器已禁用. 请在配置文件中查看 <code>\'config_editor\' => \'disabled\'</code>.',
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
