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
Dict::Add('FR FR', 'French', 'Français', [
	'Menu:ConfigFileEditor' => 'Éditeur de texte brut',
	'config-edit-title' => 'Éditeur du Fichier de Configuration',
	'config-edit-intro' => 'Attention: une configuration incorrecte peut rendre '.ITOP_APPLICATION_SHORT.' inopérant pour tous les utilisateurs!',
	'config-apply' => 'Enregistrer',
	'config-apply-title' => 'Enregistrer (Ctrl+S)',
	'config-cancel' => 'Annuler (restaurer)',
	'config-saved' => 'Configuration enregistrée.',
	'config-confirm-cancel' => 'Vos modifications seront perdues.',
	'config-no-change' => 'Aucun changement : le fichier n\'a pas été altéré.',
	'config-reverted' => 'Vos modifications ont été écrasées par la version enregistrée.',
	'config-parse-error' => 'Ligne %2$d: %1$s.<br/>Le fichier n\'a PAS été modifié.',
	'config-current-line' => 'Ligne en édition : %1$s',
	'config-saved-warning-db-password' => 'Configuration enregistrée. Les sauvegardes ne fonctionneront pas à cause du format du mot de passe de la base.',
	'config-error-transaction' => 'Erreur : La transaction n\'est plus valide. Les modifications n\'ont <b>PAS</b> été enregistrées.',
	'config-error-file-changed' => 'Erreur : La configuration a été modifiée depuis que vous l\'avez ouvert. Vos modifications ne peuvent <b>PAS</b> être enregistrées. Rechargez la page et recommencez.',
	'config-not-allowed-in-demo' => 'Désolé, '.ITOP_APPLICATION_SHORT.' est en <b>mode démonstration</b> : la configuration ne peut pas être modifiée.',
	'config-interactive-not-allowed' => 'La modification interactive de la configuration n\'est pas autorisée. Voir le paramètre <code>\'config_editor\' => \'disabled\'</code> dans le fichier de configuration.',
	'config-sensitive-managed-by-sysadmin' => 'Certains paramètres sont désormais sous la responsabilité de l\'administrateur système : ils sont stockés dans un fichier dédié et ne sont plus accessibles depuis l\'interface. Paramètres concernés :',
	'config-sensitive-shadowed' => 'Le fichier de configuration contient encore des paramètres sensibles : %1$s. Ils sont toujours lus depuis ce fichier (un avertissement est journalisé), signalés dans l\'éditeur par une icône d\'avertissement et conservés à l\'enregistrement, afin qu\'aucune valeur ne soit perdue. Demandez à l\'administrateur système de les déplacer dans le fichier de configuration sensible (exécution du setup, ou <code>php setup/validate-sensitive-config.php --fix --env=%2$s</code>).',
	'config-sensitive-declassified-in-store' => 'Les paramètres suivants ont été déclassés dans sensitive.parameters.env.local mais sont encore présents dans sensitive-config-itop.yml, où ils sont ignorés : %1$s. Demandez à l\'administrateur système de réconcilier les fichiers avec <code>php setup/validate-sensitive-config.php --fix --env=%2$s</code>. L\'enregistrement dans cet éditeur ne corrige pas le fichier YAML.',
	'config-sensitive-write-refused' => 'Erreur : les paramètres sensibles ne peuvent pas être définis dans cet éditeur : %1$s. La configuration n\'a <b>PAS</b> été modifiée.',
	'config-sensitive-env-refused' => 'Erreur : la configuration référence des variables d\'environnement ou serveur portant des paramètres sensibles (ou utilise $GLOBALS, des variables dynamiques, ou des index non littéraux de $_SERVER / $_ENV). La configuration n\'a <b>PAS</b> été modifiée.',
	'config-sensitive-managed-by-sysadmin-title' => 'Gestion des paramètres sensibles',
	'config-sensitive-separate-file' => 'Les paramètres sensibles sont gérés par l\'administrateur système dans un fichier à part et ne peuvent pas être définis dans cet éditeur.',
	'config-sensitive-label' => 'Paramètres sensibles',
	'config-sensitive-notify-button' => 'Prévenir l\'administrateur système',
	'config-sensitive-notify-sent' => 'L\'administrateur système a été prévenu par email.',
	'config-sensitive-notify-no-recipient' => 'Aucune adresse email de l\'administrateur système n\'est enregistrée (ITOP_SENSITIVE_ADMIN_EMAIL dans sensitive.parameters.env.local, ou demandée par le setup).',
	'config-sensitive-notify-failed' => 'L\'email n\'a pas pu être envoyé à l\'administrateur système.',
	'config-sensitive-notify-nothing' => 'Il n\'y a plus rien à signaler, rechargez la page.',
]);
