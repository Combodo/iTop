<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     https://opensource.org/licenses/AGPL-3.0
 */

Dict::Add('FR FR', 'French', 'Français', $aEntries = [
	'Setup:SensitiveConfig:Check:Missing' => 'Le fichier des paramètres sensibles <b>%1$s</b> n\'existe pas (ou plus), et les paramètres sensibles suivants ne sont pas non plus dans le fichier de configuration : <code>%2$s</code>. Restaurez le fichier, ou demandez-le à l\'administrateur système, avant de lancer le setup.',
	'Setup:SensitiveConfig:Check:Incomplete' => 'Le fichier des paramètres sensibles ne contient pas les paramètres suivants, qui ne sont définis que dans le fichier de configuration : <code>%1$s</code>. Ils sont toujours lus depuis le fichier de configuration (un avertissement est journalisé) et y sont conservés, car le setup ne peut pas les ajouter au fichier des paramètres sensibles. Demandez à l\'administrateur système de les déplacer (commande : <code>%2$s</code>).',
	'Setup:SensitiveConfig:Check:WillBeAdded' => 'Les paramètres sensibles suivants ne sont définis que dans le fichier de configuration : <code>%2$s</code>. Le setup va les ajouter au fichier des paramètres sensibles <b>%1$s</b>.',
	'Setup:SensitiveConfig:Check:InvalidLocation' => 'Emplacement du fichier de configuration sensible invalide : %1$s.',
	'Setup:SensitiveConfig:DBParameters' => 'Les paramètres de base de données sont lus côté serveur dans la configuration existante : ils sont gérés par l\'administrateur système et ne sont pas affichés.',
]);

return $aEntries;
