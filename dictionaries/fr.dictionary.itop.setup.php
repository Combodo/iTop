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
	'Setup:SensitiveConfig:Path:Invalid' => 'L\'emplacement du fichier des paramètres sensibles contient des caractères invalides.',
	'Setup:SensitiveConfig:Path:NotAbsolute' => 'L\'emplacement du fichier des paramètres sensibles doit être un chemin absolu.',
	'Setup:SensitiveConfig:Path:NotReadable' => 'Le fichier des paramètres sensibles <b>%1$s</b> existe mais ne peut pas être lu par l\'utilisateur du serveur web.',
	'Setup:SensitiveConfig:Path:NotWritable' => 'Le fichier des paramètres sensibles <b>%1$s</b> ne peut pas être créé : l\'utilisateur du serveur web n\'a pas les droits d\'écriture sur son répertoire.',
	'Setup:SensitiveConfig:Email:Label' => 'Email(s) de l\'administrateur système (optionnel, séparés par des virgules) :',
	'Setup:SensitiveConfig:Email:Invalid' => 'Adresse email invalide : %1$s.',
	'Setup:SensitiveConfig:Modal:Title' => 'Paramètres sensibles',
	'Setup:SensitiveConfig:Modal:Intro' => 'Les valeurs des paramètres suivants sont stockées dans un fichier séparé géré par l\'administrateur système (les paramètres de modules ne s\'appliquent que si le module est installé) :',
	'Setup:SensitiveConfig:Modal:Documentation' => 'Lire la documentation',
	'Setup:SensitiveConfig:Modal:Close' => 'Fermer',
	'Setup:SensitiveConfig:Check:Missing' => 'Le fichier des paramètres sensibles <b>%1$s</b> n\'existe pas (ou plus), et les paramètres sensibles suivants ne sont pas non plus dans le fichier de configuration : <code>%2$s</code>. Restaurez le fichier, ou demandez-le à l\'administrateur système, avant de lancer le setup.',
	'Setup:SensitiveConfig:Check:Incomplete' => 'Le fichier des paramètres sensibles ne contient pas les paramètres suivants, qui ne sont définis que dans le fichier de configuration : <code>%1$s</code>. Ils sont toujours lus depuis le fichier de configuration (un avertissement est journalisé) et y sont conservés, car le setup ne peut pas les ajouter au fichier des paramètres sensibles. Demandez à l\'administrateur système de les déplacer (commande : <code>%2$s</code>).',
	'Setup:SensitiveConfig:Check:WillBeAdded' => 'Les paramètres sensibles suivants ne sont définis que dans le fichier de configuration : <code>%2$s</code>. Le setup va les ajouter au fichier des paramètres sensibles <b>%1$s</b>.',
	'Setup:SensitiveConfig:Check:InvalidLocation' => 'Emplacement du fichier de configuration sensible invalide : %1$s.',
	'Setup:SensitiveConfig:Check:DBConflict' => 'Le fichier de configuration sensible définit déjà des valeurs différentes pour les paramètres de base de données suivants : %1$s. Saisissez les valeurs qu\'il contient, ou supprimez ce fichier avant une nouvelle installation.',
	'Setup:SensitiveConfig:DBParameters' => 'Les paramètres de base de données sont lus côté serveur dans la configuration existante et seront déplacés dans le fichier des paramètres sensibles, géré par l\'administrateur système. Ils ne sont pas affichés.',
	'Setup:SensitiveConfig:Mail:Subject' => '%1$s : instructions concernant le fichier des paramètres sensibles',
	'Setup:SensitiveConfig:Mail:Body' => 'Bonjour,'."\n\n"
		.'Le setup de %1$s vient de déplacer les paramètres sensibles de l\'application (mot de passe de la base de données, clé de chiffrement, ...) dans un fichier séparé. Ce fichier relève de la responsabilité de l\'administrateur système.'."\n\n"
		.'Fichier des paramètres sensibles : %2$s'."\n"
		.'Fichier définissant son emplacement : %3$s'."\n"
		.'Paramètres concernés : %4$s'."\n\n"
		.'Veillez à ce que ce fichier soit sauvegardé et protégé, et que l\'utilisateur du serveur web puisse le lire. Commandes suggérées :'."\n"
		.'%5$s'."\n\n"
		.'Documentation : %6$s',
	'Setup:SensitiveConfig:ListChanged:Mail:Subject' => '%1$s : la liste des paramètres sensibles a évolué',
	'Setup:SensitiveConfig:ListChanged:Mail:Body' => 'Bonjour,'."\n\n"
		.'Le setup de %1$s a détecté une évolution de la liste des paramètres sensibles de l\'application. Ces paramètres sont stockés dans un fichier séparé, qui relève de la responsabilité de l\'administrateur système.'."\n\n"
		.'Fichier des paramètres sensibles : %2$s'."\n"
		.'Fichier définissant son emplacement : %3$s'."\n\n"
		.'Paramètres sensibles (les nouveaux sont signalés par %4$s) :'."\n"
		.'%5$s'."\n"
		.'%6$s'."\n"
		.'Veillez à ce que les nouveaux paramètres soient définis dans le fichier des paramètres sensibles, que ce fichier soit sauvegardé et protégé, et que l\'utilisateur du serveur web puisse le lire. Commandes suggérées :'."\n"
		.'%7$s'."\n\n"
		.'Documentation : %8$s',
	'Setup:SensitiveConfig:ListChanged:Mail:New' => 'NOUVEAU',
	'Setup:SensitiveConfig:ListChanged:Mail:Removed' => 'N\'est plus sensible par défaut : %1$s',
	'Setup:SensitiveConfig:Editor:Mail:Subject' => '%1$s : des paramètres sensibles nécessitent votre attention',
	'Setup:SensitiveConfig:Editor:Mail:Body' => 'Bonjour,'."\n\n"
		.'L\'éditeur de configuration générale de %1$s a détecté des paramètres sensibles qui nécessitent l\'attention de l\'administrateur système. Seuls les noms des paramètres sont indiqués ici, jamais leurs valeurs.'."\n\n"
		.'Fichier des paramètres sensibles : %2$s'."\n"
		.'Fichier définissant son emplacement : %3$s'."\n\n"
		.'%4$s'."\n\n"
		.'Pour corriger cela, relancez le setup, ou exécutez la commande suivante depuis le répertoire racine de l\'application :'."\n"
		.'%5$s'."\n\n"
		.'Documentation : %6$s',
	'Setup:SensitiveConfig:Editor:Mail:InConfigFile' => 'Paramètres sensibles encore définis dans le fichier de configuration, à déplacer dans le fichier des paramètres sensibles : %1$s',
	'Setup:SensitiveConfig:Editor:Mail:Declassified' => 'Paramètres qui ne sont plus sensibles mais sont encore présents dans le fichier des paramètres sensibles, où ils sont ignorés : %1$s',
]);

return $aEntries;
