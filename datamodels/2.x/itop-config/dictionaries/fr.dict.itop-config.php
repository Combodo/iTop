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
	'config-sensitive-managed-by-sysadmin' => 'Les paramètres sensibles sont désormais gérés par l\'administrateur système et ne sont plus disponibles dans l\'éditeur de configuration.<br>Consultez la documentation pour en savoir plus sur la configuration sensible et les bonnes pratiques pour adapter la liste des paramètres sensibles à vos besoins.',
	'config-sensitive-shadowed' => 'Certains paramètres sensibles sont présents dans la configuration générale et devraient être déplacés dans le fichier de configuration sensible.',
	'config-sensitive-declassified-in-store' => 'Certains paramètres non sensibles sont présents dans le fichier de configuration sensible et devraient être déplacés dans la configuration générale.',
	'config-sensitive-added-missing-from-store' => 'Certains paramètres déclarés sensibles ne sont pas définis dans le fichier de configuration sensible, leur valeur par défaut est donc utilisée et ils devraient y être définis.',
	'config-sensitive-write-refused' => 'Les paramètres sensibles ne peuvent pas être définis dans cet éditeur. La configuration n\'a <b>PAS</b> été modifiée.',
	'config-sensitive-line-shadowed' => 'Ce paramètre sensible doit être géré par l\'administrateur système. Il est toujours lu depuis ce fichier : demandez à l\'administrateur système de le déplacer dans le fichier de configuration sensible.',
	'config-sensitive-line-declassified' => 'Ce paramètre n\'est pas sensible mais il est aussi présent dans le fichier de configuration sensible, où il est ignoré. Informez l\'administrateur système pour qu\'il le déplace dans la configuration générale.',
	'config-sensitive-keys-concerned' => 'Paramètres : %1$s',
	'config-sensitive-inform-admin' => 'Informez l\'administrateur système pour qu\'il procède à la bascule.',
	'config-sensitive-list-title' => 'Liste des paramètres sensibles',
	'config-sensitive-section-core' => 'Paramètres du cœur',
	'config-sensitive-line-refused' => 'Les paramètres sensibles ne peuvent pas être définis dans cet éditeur : supprimez cette ligne.',
	'config-sensitive-env-refused' => 'Erreur : la configuration référence des variables d\'environnement ou serveur portant des paramètres sensibles (ou utilise $GLOBALS, des variables dynamiques, ou des index non littéraux de $_SERVER / $_ENV). La configuration n\'a <b>PAS</b> été modifiée.',
	'config-sensitive-managed-by-sysadmin-title' => 'Paramètres sensibles',
	'config-sensitive-separate-file' => 'Les paramètres sensibles sont gérés par l\'administrateur système dans un fichier à part et ne peuvent pas être définis dans cet éditeur.',
	'config-sensitive-label' => 'Paramètres sensibles',
	'config-sensitive-learn-more' => 'Lire la documentation',
	'config-sensitive-description:db_host' => 'Nom ou adresse du serveur de base de données',
	'config-sensitive-description:db_name' => 'Nom de la base de données',
	'config-sensitive-description:db_user' => 'Compte utilisateur utilisé pour se connecter à la base de données',
	'config-sensitive-description:db_pwd' => 'Mot de passe du compte utilisateur utilisé pour se connecter à la base de données',
	'config-sensitive-description:db_subname' => 'Préfixe des noms des tables dans la base de données',
	'config-sensitive-description:encryption_key' => 'Clé utilisée pour chiffrer les données sensibles stockées dans la base de données',
	'config-sensitive-description:allowed_login_types' => 'Méthodes d\'authentification autorisées pour se connecter, séparées par |',
	'config-sensitive-excluded' => 'exclu',
	'config-sensitive-added' => 'ajouté',
	'config-sensitive-excluded-tooltip' => 'Exclu par l\'administrateur système',
	'config-sensitive-added-tooltip' => 'Ajouté par l\'administrateur système',
]);
