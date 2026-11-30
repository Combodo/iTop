# Sensitive configuration reconciliation

Setup displays an information notice before execution and on the completion
screen for every installation or upgrade. It lists the effective sensitive
classification (names only), the environment-specific YAML path and the system
administrator's responsibility once the mode is enabled. Existing installations
without YAML are encouraged to switch explicitly with `--fix`; displaying the
notice never activates the mode or changes configuration files.

The system administrator can check an environment without changing any files:

```sh
sudo -u www-data php setup/validate-sensitive-config.php --check --env=production
```

For an existing installation, separate configuration is activated only on request.
Prepare the destination directory and run the filesystem-only reconciliation tool:

```sh
sudo mkdir -p /etc/itop/production
sudo env ITOP_SENSITIVE_CONFIG_PATH=/etc/itop \
  php setup/validate-sensitive-config.php --fix --env=production --web-user=www-data
```

The root directory is configurable with `ITOP_SENSITIVE_CONFIG_PATH`; the tool
always appends `<environment>/sensitive-config-itop.yml`. The same environment
variable must be available to PHP serving the application and to the CLI.

`--fix` displays a plan and requires typing `APPLY`. It moves sensitive parameters
from PHP to YAML and non-sensitive parameters in the opposite direction according
to the effective classification. Identical duplicates are removed from the wrong
file. Conflicts are reported with SHA-256 fingerprints and block all changes:
the administrator must edit the files to select the intended value and rerun.
Computed PHP values and ambiguous configuration array mutations require manual
reconciliation; the fixer never executes configuration PHP.
Unsupported sensitive routing and movements that would trim YAML values also
require manual correction.

Removing a parameter through `.local` changes its classification, not its storage.
If it remains in YAML, the configuration editor warns that this value is ignored
and asks the system administrator to run `--fix`. The warning disappears once
the files have been reconciled; saving through the editor does not modify YAML.

Before replacing either file, the tool creates timestamped `.backup-*` files next
to the originals, with private permissions. Those files contain the original
values and must be protected or moved to a system-controlled backup location.
They are excluded from iTop application backups. `data/sensitive.parameters.env`
and its `.local` overrides are never modified by `--fix`.

YAML is normalized without resolving placeholders. Run with sufficient OS
privileges to apply file ownership and read-only permissions; otherwise the tool
prints remediation commands and returns a non-zero exit code. Parent directories
must also be controlled by the system administrator: the web server must be able
to traverse them but not replace their contents.

On Windows, use an OS administrator account and specify the web server identity
with `--web-user` (default: `IIS_IUSRS`). Review the directory ACLs as well as the
file ACLs.

Exit codes are `0` for success, `1` for errors, conflicts, cancellation or remaining
permission issues, and `2` for invalid arguments. An interrupted reconciliation
may leave duplicate entries; keep the timestamped backups and rerun the check.
