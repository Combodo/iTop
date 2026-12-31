<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     https://opensource.org/licenses/AGPL-3.0
 */

Dict::Add('FR FR', 'French', 'Français', $aEntries = [
	'Setup:SensitiveConfig:Section' => 'Paramètres sensibles',
	'Setup:SensitiveConfig:Explanation' => 'Les paramètres sensibles de l\'application (mot de passe de la base de données, clé de chiffrement, ...) sont désormais stockés dans un fichier séparé, en dehors du fichier de configuration. Ce fichier relève de la responsabilité de l\'administrateur système.',
	'Setup:SensitiveConfig:ShowParameters' => 'Voir la liste des paramètres concernés',
	'Setup:SensitiveConfig:Path:Label' => 'Emplacement du fichier des paramètres sensibles :',
	'Setup:SensitiveConfig:Path:Locked' => 'Le fichier des paramètres sensibles existe déjà : son emplacement ne peut plus être modifié depuis le setup.',
	'Setup:SensitiveConfig:Path:Invalid' => 'L\'emplacement du fichier des paramètres sensibles contient des caractères invalides.',
	'Setup:SensitiveConfig:Path:NotAbsolute' => 'L\'emplacement du fichier des paramètres sensibles doit être un chemin absolu.',
	'Setup:SensitiveConfig:Path:NotReadable' => 'Le fichier des paramètres sensibles <b>%1$s</b> existe mais ne peut pas être lu par l\'utilisateur du serveur web.',
	'Setup:SensitiveConfig:Path:NotWritable' => 'Le fichier des paramètres sensibles <b>%1$s</b> ne peut pas être créé : l\'utilisateur du serveur web n\'a pas les droits d\'écriture sur son répertoire.',
	'Setup:SensitiveConfig:Modal:Title' => 'Paramètres sensibles',
	'Setup:SensitiveConfig:Modal:Intro' => 'Les valeurs des paramètres suivants sont stockées dans un fichier séparé géré par l\'administrateur système (les paramètres de modules ne s\'appliquent que si le module est installé) :',
	'Setup:SensitiveConfig:Modal:Documentation' => 'Lire la documentation',
	'Setup:SensitiveConfig:Modal:Close' => 'Fermer',
	'Setup:SensitiveConfig:Check:Missing' => 'Le fichier des paramètres sensibles <b>%1$s</b> n\'existe pas (ou plus), et les paramètres sensibles suivants ne sont pas non plus dans le fichier de configuration : <code>%2$s</code>. Restaurez le fichier, ou demandez-le à l\'administrateur système, avant de lancer le setup.',
	'Setup:SensitiveConfig:Check:Incomplete' => 'Le fichier des paramètres sensibles ne contient pas les paramètres suivants, qui ne sont définis que dans le fichier de configuration : <code>%1$s</code>. Ils sont toujours lus depuis le fichier de configuration (un avertissement est journalisé) et y sont conservés, car le setup ne peut pas les ajouter au fichier des paramètres sensibles. Demandez à l\'administrateur système de les déplacer (commande : <code>%2$s</code>).',
	'Setup:SensitiveConfig:Check:WillBeAdded' => 'Les paramètres sensibles suivants ne sont définis que dans le fichier de configuration : <code>%2$s</code>. Le setup va les ajouter au fichier des paramètres sensibles <b>%1$s</b>.',
	'Setup:SensitiveConfig:Check:Writable' => 'Le fichier des paramètres sensibles peut être modifié par l\'utilisateur du serveur web, et donc par le setup. Il devrait être en lecture seule pour cet utilisateur. Demandez à l\'administrateur système de le protéger.',
	'Setup:SensitiveConfig:Check:OverridesWritable' => 'Le fichier de classification des paramètres sensibles (data/sensitive.parameters.env.local) peut être modifié par l\'utilisateur du serveur web. Il localise le fichier des paramètres sensibles et sélectionne les paramètres protégés : il devrait être en lecture seule pour cet utilisateur. Demandez à l\'administrateur système de le protéger.',
	'Setup:SensitiveConfig:Check:InvalidLocation' => 'Emplacement du fichier de configuration sensible invalide : %1$s.',
	'Setup:SensitiveConfig:Check:DBConflict' => 'Le fichier de configuration sensible définit déjà des valeurs différentes pour les paramètres de base de données suivants : %1$s. Saisissez les valeurs qu\'il contient, ou supprimez ce fichier avant une nouvelle installation.',
	'Setup:SensitiveConfig:Done:NotMoved' => 'Le setup ne peut pas modifier le fichier des paramètres sensibles. Les paramètres sensibles suivants ont donc été écrits dans le fichier de configuration : <code>%1$s</code>. Avant de saisir leurs vraies valeurs, demandez à l\'administrateur système de les déplacer (commande : <code>%2$s</code>).',
	'Setup:SensitiveConfig:DBParameters' => 'Les paramètres de base de données sont lus côté serveur dans la configuration existante et seront déplacés dans le fichier des paramètres sensibles, géré par l\'administrateur système. Ils ne sont pas affichés.',
]);

return $aEntries;
