<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     https://opensource.org/licenses/AGPL-3.0
 */

Dict::Add('FR FR', 'French', 'Français', $aEntries = [
	'Setup:SensitiveConfig:Title' => 'Administration séparée de la configuration sensible',
	'Setup:SensitiveConfig:Active' => 'La configuration séparée est activée. Les paramètres classés sensibles sont lus dans le fichier YAML dédié, et non dans config-itop.php. Ils ne peuvent être ni consultés ni modifiés dans l\'éditeur de configuration iTop.',
	'Setup:SensitiveConfig:NewInstallation' => 'Pour cette nouvelle installation, le setup créera automatiquement un fichier YAML dédié à la configuration sensible. Les paramètres classés sensibles ne seront plus consultables ni modifiables dans l\'éditeur de configuration iTop.',
	'Setup:SensitiveConfig:OptIn' => 'La configuration sensible séparée est désormais disponible et recommandée pour les installations existantes. Cette mise à jour ne l\'active pas automatiquement : sans fichier YAML, le comportement actuel de la configuration reste inchangé.',
	'Setup:SensitiveConfig:Responsibility' => 'Contactez votre administrateur système pour organiser la bascule ou confirmer le transfert de responsabilité. Une fois le mode activé, la gestion de ces paramètres relève de l\'administrateur système ayant accès au filesystem, et non de l\'administrateur fonctionnel iTop.',
	'Setup:SensitiveConfig:Parameters' => 'Paramètres classés sensibles, overrides locaux inclus (les paramètres de modules ne s\'appliquent que si le module est installé) : <code>%1$s</code>.',
	'Setup:SensitiveConfig:Path' => 'Fichier YAML dédié à cet environnement : <code>%1$s</code>. Son répertoire racine est configurable avec <code>ITOP_SENSITIVE_CONFIG_PATH=&lt;chemin absolu&gt;</code> dans <code>data/sensitive.parameters.env.local</code> ; le sous-répertoire de l\'environnement est toujours conservé.',
	'Setup:SensitiveConfig:Activation' => 'Pour basculer, demandez à l\'administrateur système de préparer le répertoire de destination et d\'exécuter <code>php setup/validate-sensitive-config.php --fix --env=%1$s</code> avec le même paramétrage de chemin que l\'application. La commande affiche un plan, crée des sauvegardes et exige une confirmation explicite <code>APPLY</code> avant d\'activer le mode.',
	'Setup:SensitiveConfig:Check:Exists' => 'Le fichier de configuration sensible <b>%1$s</b> existe : l\'administration séparée de la configuration sensible est activée.',
	'Setup:SensitiveConfig:Check:Writable' => 'Le fichier de configuration sensible <b>%1$s</b> peut être créé par l\'application.',
	'Setup:SensitiveConfig:Check:NotWritable' => 'Le fichier de configuration sensible <b>%1$s</b> ne peut pas être écrit par l\'application : son répertoire n\'est pas accessible en écriture. Une nouvelle installation conservera les paramètres sensibles dans config-itop.php. Demandez à l\'administrateur système de rendre le répertoire accessible en écriture pendant le setup, ou d\'activer ensuite la configuration séparée avec <code>php setup/validate-sensitive-config.php --fix --env=%2$s</code>.',
	'Setup:SensitiveConfig:Check:InvalidLocation' => 'Emplacement du fichier de configuration sensible invalide : %1$s.',
	'Setup:SensitiveConfig:DBParameters' => 'Les paramètres de base de données sont lus côté serveur dans la configuration existante : ils sont gérés par l\'administrateur système et ne sont pas affichés.',
]);

return $aEntries;
