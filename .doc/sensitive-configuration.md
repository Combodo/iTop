# Sensitive configuration reconciliation

The sensitive configuration file is created by the setup (installation or upgrade),
which also displays an information notice before execution and on the completion
screen. It lists the effective sensitive classification (names only), the
environment-specific YAML path and the system administrator's responsibility.

The prerequisites step of the setup displays a security issue when the web server user can modify an
existing sensitive configuration file (write permission, ACL, or ownership of the file). Neither the path
of the file nor the command to protect it are displayed: run `setup/validate-sensitive-config.php --check`
as the web server user to get them. It does not block the setup: a file created by the setup belongs to the web server user until
the system administrator takes it over. Once protected, the setup can no longer add parameters to it (see below).
The permissions of its directory are not checked: a user who can write in it can still replace the file.
The same security issue is displayed when the classification file `data/sensitive.parameters.env.local`, which locates
the sensitive configuration file and selects the protected parameters, can be modified by the web server user.

The system administrator can check an environment without changing any files:

```sh
sudo php setup/validate-sensitive-config.php
```

`--check` is the default command, and `--env` defaults to `production`. The output lists the files, the findings
(errors first), the parameters to reconcile with the action that `--fix` would take (`MOVE`, `DEDUPE` or `CONFLICT`),
a summary and the next step to run. Colors are only used on a terminal and disabled by `NO_COLOR`.
`--help` lists the commands and options with examples.

The tool is meant to be run as root; `--check` also works as the web server user. On Linux, `--check` warns (`W_PERMS`)
unless the sensitive configuration file belongs to root, has the group of the web server user (`--web-user`, default: the
first existing user among `www-data`, `apache`, `nginx`, `http`, `www` and `httpd`) and is read-only for both (`0440`).
The same applies to `data/sensitive.parameters.env.local` when it exists (`W_PERMS_LOCAL`): it locates the sensitive
configuration file (`ITOP_SENSITIVE_CONFIG_PATH`) and selects the protected parameters, so a user who can modify it (by default,
the web server user, as `data/` is writable) could redirect the file or declassify parameters. The setup never writes it:
only this tool does, as root, and `--fix` applies the same ownership and permissions to both files.

When the sensitive configuration file is missing, both `--check` and `--fix` stop
after an `ERROR` line: run the setup to create it. They
must be run on the machine (or in the container) that holds the file.

When iTop runs without this file (deleted, not mounted, or in a directory that the web server cannot
access), an error giving its expected path is written in `log/error.log` (`Security` channel). The
sensitive parameters are then read from the configuration file, or have their default value.

When the user confirms the setup (the wizard itself never writes the sensitive
configuration file), parameters that became sensitive (for instance after an upgrade)
and that are only defined in the configuration file are automatically added to the
existing sensitive configuration file, without changing its other content. This
requires the web server user to be able to update the file (owner or root, writable
directory). Otherwise, for instance with a root-owned file, the setup displays a warning with the
command below and leaves them in the configuration file, where they are still read.

During an upgrade of an instance whose sensitive configuration file is in use, the setup
does not ask, display nor send to the browser the application URL (`app_root_url`) and the
path of Graphviz (`graphviz_path`) when they are sensitive: it reads them from the sensitive
configuration file. An installation still asks for them, to initialize the file.

An installation can also find a sensitive configuration file that already exists (provisioned by the
system administrator, or kept from a previous installation). The file is then the reference:
its values replace the ones generated or entered in the setup (for instance the encryption key, which is
random for a new installation), and the setup never modifies it. The database parameters entered in the
setup must be the same as the ones of the file, otherwise the setup reports a conflict. A sensitive
parameter that the file does not contain is written in the configuration file, where it is still read.

The reconciliation tool is needed to handle other cases: when the list of sensitive
parameters is overridden in `data/sensitive.parameters.env.local`, when a parameter
is defined in both files, or when the setup cannot update the file. It moves sensitive
parameters that are still in the configuration file into the sensitive configuration
file (filesystem only):

```sh
sudo php setup/validate-sensitive-config.php --fix
```

The confirmation can be skipped with `--yes` (or `-y`), for scripts.

To store the file outside of `conf/`, prepare the destination directory and set its
location before running the setup:

```sh
sudo mkdir -p /etc/itop/production
echo 'ITOP_SENSITIVE_CONFIG_PATH=/etc/itop' | sudo tee -a data/sensitive.parameters.env.local
```

The root directory of the YAML file is set by an `ITOP_SENSITIVE_CONFIG_PATH=<absolute path>`
line in `data/sensitive.parameters.env.local`, next to the classification overrides
(`+<parameter>` / `-<parameter>` lines). It is read from this file only, so the
application, the setup and the CLI always use the same location; environment and
web server variables are ignored. Without this line, the root directory is `conf/`.
The setup, and the CLI when it creates the file, always write this line, even for the default location.
A relative path is refused. The tool always appends
`<environment>/sensitive-config-itop.yml`.

`data/sensitive.parameters.env` is regenerated by every setup (installation or
upgrade), whether separate configuration is enabled or not. It gives:
- the location of the sensitive configuration as `ITOP_SENSITIVE_CONFIG_PATH=<root directory>`
  (`conf/` unless redefined in `.local`), followed by the YAML file of the environment
  being set up (informative);
- the list of sensitive parameters (baseline), including the settings declared as sensitive by
  the installed modules (see below). iTop reads the module settings from this list, as it cannot
  discover the modules at each request.

Never edit it. To redefine the location or the list of sensitive parameters, use
`data/sensitive.parameters.env.local`: `ITOP_SENSITIVE_CONFIG_PATH=<absolute path>`,
`+<parameter>` to add a parameter, `-<parameter>` to remove one.

The tool can maintain the `+` / `-` lines for you, and keeps the configuration files consistent
with the new classification in the same run:

```
php setup/validate-sensitive-config.php --add=my_param,my-module.my_setting --remove=other_param
```

`--add` and `--remove` (comma separated lists, repeatable) imply `--fix`: the plan shows the
classification changes and the parameters to move, and nothing is written before `APPLY`.
The `.local` file stays minimal (an addition cancels a matching `-` line and is only written for a
parameter that is not already in the baseline, and the other way round for a removal), its other
lines are kept, and with `--backup` a timestamped backup is created before it is modified.

`--clean` drops the lines of `data/sensitive.parameters.env.local` that have no effect, such as a `+access_mode` line
(see below), a duplicate, an invalid line, a `+` line for a parameter that is already sensitive by default, or a `-` line
for a parameter that is not. The plan lists the lines dropped (by number, never their content), the effective list of
sensitive parameters does not change, and the comments and the location of the store are kept. Like `--add` and `--remove`,
it also adds the missing `+` before the parameters written without a sign. Used alone, it only cleans that file (plan, `APPLY`
confirmation and optional `--backup`) and does not move any parameter between the configuration files; combined with `--fix`,
`--add` or `--remove`, the files are reconciled as well.

`access_mode` can never be classified as sensitive, as iTop and the setup change it while running (read-only mode during
a setup). The same goes for the legacy settings that are not declared in `Config::$m_aSettings` and cannot be routed to the
sensitive store (`csv_import_charsets`, `default_language`, `encryption_library`, `fast_reload_interval`, `log_global`, `log_issue`,
`log_notification`, `log_web_service`, `max_display_limit`, `min_display_limit`, `password_hash_algo`, `secure_connection_required`
and `standard_reload_interval`; `encryption_key` and `allowed_login_types` are the legacy settings that can be classified). The list of such parameters is in the code (`SensitiveParameters::NEVER_SENSITIVE`) and cannot be overridden: a
`+<parameter>` line is ignored, with a warning in the setup log and in `--check`, and `--add` refuses them. A value found in the
sensitive configuration file is ignored: the configuration editor reports it, and `--fix` moves it back to the configuration file.

`--fix` displays a plan and requires typing `APPLY`. It moves sensitive parameters
from PHP to YAML and non-sensitive parameters in the opposite direction according
to the effective classification. Identical duplicates are removed from the wrong
file. Conflicts are reported with SHA-256 fingerprints and block all changes:
the administrator must edit the files to select the intended value and rerun.
Computed PHP values and ambiguous configuration array mutations require manual
reconciliation; the fixer never executes configuration PHP.
Unsupported sensitive routing and movements that would trim YAML values also
require manual correction.

A sensitive parameter that is only defined in the configuration file (not yet moved to
the sensitive configuration file) is still read from it, and a warning is logged on the
`Security` channel (names only, once per process). The setup moves such parameters when it
can update the sensitive configuration file, and keeps them in the configuration file
otherwise, with a warning. In the meantime, the general configuration editor displays
them, marks their line with a warning icon and keeps them when the configuration is
saved, so that no value is lost. The editor never allows adding a new sensitive
parameter to the file.

When the sensitive configuration file is in use, the editor shows a "Sensitive parameters"
button on the right of its other buttons. A click opens an informative modal that explains that these
parameters are now under the responsibility of the system administrator and no longer accessible
from the interface, then lists them (names only).

The warnings above are displayed in a warning alert in the page itself, above the editor.

Removing a parameter through `.local` changes its classification, not its storage.
If it remains in YAML, the configuration editor warns that this value is ignored
and asks the system administrator to run `--fix`. The warning disappears once
the files have been reconciled; saving through the editor does not modify YAML.

Conversely, a parameter added through `.local` (`+<parameter>`) but set neither in YAML nor
in the configuration file keeps its default value: the configuration editor warns about it
and asks the system administrator to set it in YAML or to remove it from `.local`.

With `--backup`, the tool creates timestamped `.backup-*` files before replacing either file
(none by default), with private permissions. They are all created in the directory of the
sensitive configuration file (`<ITOP_SENSITIVE_CONFIG_PATH>/<env>/`, `conf/<env>/` by default),
including the backup of `config-itop.php`, which may hold sensitive values. `--backup-dir=<path>` (which implies `--backup`)
selects another directory: it must be an absolute path to an existing directory writable by the system administrator. Those files
contain the original values and must be protected or moved to a system-controlled backup location.
They are excluded from iTop application backups, which include `data/sensitive.parameters.env.local`
(names only, restored in place) but never the sensitive configuration file. `data/sensitive.parameters.env`
and its `.local` overrides are never modified by `--fix` alone (only `--add` / `--remove` change the latter).

YAML is normalized without resolving placeholders. Each parameter is preceded by comments giving,
as in the configuration file, its description (which states the allowed values, if any), its type and its
default value (in YAML syntax), so that the system administrator does not need the console to know what it expects:

```yaml
# email_transport_smtp.port: port number (optional)
#	type: integer
#	default: 25
email_transport_smtp.port: 25
```

Module settings are described the same way, without default value, when their module gives a definition
(see [Settings declared as sensitive by a module](#settings-declared-as-sensitive-by-a-module)).
The other comments, added by hand, are not kept by `--fix`. Run with sufficient OS
privileges to apply file ownership and read-only permissions; otherwise the tool
prints remediation commands and returns a non-zero exit code. Parent directories
must also be controlled by the system administrator: the web server must be able
to traverse them but not replace their contents.

On Windows, use an OS administrator account and specify the web server identity
with `--web-user` (default: `IIS_IUSRS`). Review the directory ACLs as well as the
file ACLs.

Exit codes are `0` for success, `1` for errors, conflicts, cancellation or remaining
permission issues, and `2` for invalid arguments. An interrupted reconciliation
may leave duplicate entries; keep the backups, if any, and rerun the check.

## Settings declared as sensitive by a module

iTop holds no list of sensitive module settings: a setting that its module does not declare is a regular one (unless added in `.local`).
A module declares its sensitive settings in its `module.<name>.php`, with a `settings_definitions`
entry next to `settings` (same shape as the `'sensitive' => true` flag of the core parameters):

```php
'settings' => [
	'api_key' => '',
	'url' => 'https://example.com',
],
'settings_definitions' => [
	'api_key' => ['sensitive' => true],
],
```

`settings` is unchanged, and iTop versions older than 3.2.5 ignore the unknown `settings_definitions` key:
the same module can be installed on them (the setting is then a regular one).

A definition can also give the `type`, `description` and `default` of the setting (all optional), as the core parameters do:

```php
'settings_definitions' => [
	'api_key' => [
		'sensitive' => true,
		'type' => 'string',
		'description' => 'Key of the remote API',
		'default' => '',
	],
],
```

- `default` is the value given to the setting by the setup when it is not defined yet. It takes precedence over the value of `settings`, which is
  used when there is no `default` (or a `null` one). Keep `settings` too if the module supports iTop versions older than 3.2.5, as they only read
  this one. An array is replaced as a whole, the two are not merged.
- `type` and `description` are documentation: `GetModuleSetting()` does not cast the value. They are written as comments above the setting in the
  sensitive configuration file, by the setup when it adds the setting and by `--fix` for every setting:

  ```yaml
  modules:
    my-module:
      # my-module.api_key: Key of the remote API
      #	type: string
      api_key: your-api-key
  ```

  They must be literal texts: the files of the modules are parsed, not executed, as `--fix` may be run by a more privileged user than the web
  server. A computed text (`Dict::S()`, a variable...) is ignored.

A setting is sensitive as a whole, whatever its value: a key inside an array cannot be declared separately. When only one key is secret
(e.g. an API key among other options), either the whole setting is sensitive, or the module holds the secret in a setting of its own.

In the sensitive configuration file, the settings of the modules are written as in the configuration file, in a `modules` section
(the flat form `<module>.<setting>: ...` is read too). The value found there replaces the whole value of the setting, it is not merged with the configuration file:

```yaml
modules:
  my-module:
    api_key: your-api-key
    connection:
      url: https://example.com
      token: your-token
```

When the file already has a `modules` section, the setup adds the new settings of the modules as flat entries.

The setup discovers the declarations of the selected modules and records the resulting
`<module>.<setting>` identifiers in `data/sensitive.parameters.env`. From there they behave like the other
sensitive parameters: they are read from the sensitive configuration file, never written in the
configuration file, handled by the reconciliation tool and listed in the editor. `data/sensitive.parameters.env.local` still wins (`-<module>.<setting>`
declassifies it). Notes:
- When a module is added to an instance that already has a sensitive configuration file, the setup adds the default values of its sensitive
  settings to this file. If the web server cannot update it (e.g. after a `--fix` run by root), they are written in the configuration file,
  from which they are read until `--fix` moves them. The setup (last page and log) and the configuration editor then display a warning: run `--fix`
  before entering the actual secrets. A value that is already defined, in either file, is never replaced.
- When a module starts to declare a setting that is already in the configuration file (module upgrade),
  its value stays in the configuration file, with the usual warning, until the next setup or `--fix` moves it.
- The identifiers are only known at runtime from `data/sensitive.parameters.env`. If this file is lost,
  the setup (or any other module installation) has to be run again to record them.
