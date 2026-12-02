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
	'UI:WelcomePopup:Button:RemindLater' => 'Me le rappeler plus tard',
	'UI:WelcomePopup:Button:AcknowledgeAndNext' => 'Suivant',
	'UI:WelcomePopup:Button:AcknowledgeAndClose' => 'Fermer',
]);

// Message
Dict::Add('FR FR', 'French', 'Français', [
	'UI:WelcomePopup:Message:320_01_Welcome:Title' => 'Bienvenue sur '.ITOP_APPLICATION_SHORT.' 3.2',
	'UI:WelcomePopup:Message:320_01_Welcome:Description' => '<div>Félicitations, vous avez atterri sur '.ITOP_APPLICATION.' '.ITOP_VERSION_NAME.' !</div>
<br>
<div>Nous sommes ravis de vous présenter cette nouvelle version.</div>
<br>
<div>En plus d\'introduire de nouvelles fonctionnalités telles que la Newsroom, '.ITOP_APPLICATION_SHORT.' 3.2 inclut des correctifs de sécurité critiques, une meilleure accessibilité et d\'autres améliorations significatives visant à vous apporter stabilité et sécurité.</div>
<br>
<div>Découvrez toutes les nouvelles fonctionnalités d\'iTop et restez informé des notifications importantes grâce à notre nouvelle pop-up de bienvenue !
Nous espérons que vous apprécierez cette version autant que nous avons pris plaisir à l\'imaginer et à la créer.</div>
<br>
<div>Paramétrez vos préférences iTop pour une expérience personnalisée.</div>',
	'UI:WelcomePopup:Message:320_02_Newsroom:Title' => 'Decouvrez la newsroom',
	'UI:WelcomePopup:Message:320_02_Newsroom:Description' => '<div>Dites adieu aux boîtes de réception encombrées et bonjour aux alertes personnalisées grâce à la <a href="%1$s" target="_blank">Newsroom d\''.ITOP_APPLICATION_SHORT.'</a> !</div>
<br>
<div>La Newsroom vous permet de gérer facilement les notifications au sein de la plateforme, afin que vous puissiez rester au courant des mises à jour importantes sans avoir à vérifier constamment vos méls. Avec la possibilité de marquer les messages comme lus ou non lus, et de supprimer automatiquement les anciennes notifications, vous avez un contrôle total sur vos notifications</div>
<br>
<div>Essayez-le dès aujourd\'hui et optimisez la communication de votre '.ITOP_APPLICATION_SHORT.' !</div>',
	'UI:WelcomePopup:Message:320_03_NotificationsCenter:Title' => 'Centre de notifications',
	'UI:WelcomePopup:Message:320_03_NotificationsCenter:Description' => '<div>Comme nous savons que vous êtes déjà saturé d\'informations, vous pouvez désormais choisir facilement la manière dont vous recevez vos notifications - par mél, par chat ou même par la fonction Newsroom.</div>
<div>Vous ne voulez pas recevoir un certain type d\'alerte ? Rien de plus facile avec ces fonctionnalités de personnalisation avancées qui permettent d\'adapter votre expérience utilisateur à vos besoins.</div>
<br>
<div>Accédez à votre <a href="%1$s" target="_blank">centre de notifications</a> via la newsroom ou vos préférences et évitez la surcharge d\'information sur vos canaux de communication !</div>',
	'UI:WelcomePopup:Message:320_05_A11yThemes:Title' => 'Accessibilité de l\'interface utilisateur d\''.ITOP_APPLICATION_SHORT,
	'UI:WelcomePopup:Message:320_05_A11yThemes:Description' => '<div>Afin d\'assurer l\'accessibilité d\''.ITOP_APPLICATION_SHORT.', notre équipe a travaillé sur de <a href="%1$s" target="_blank">nouveaux thèmes pour la console</a>. Conformes aux normes WCAG, ces interfaces utilisateur visent à faciliter l\'utilisation de la solution par les utilisateurs souffrant de déficiences visuelles :
<ul>
	<li><b>Thème daltonien :</b> Conçu pour aider les utilisateurs daltoniens, ce thème se décompose en deux sous-thèmes pour s\'adapter à des cas spécifiques : </li>
		<ul>
			<li>L\'un adapté à la protanopie et à la deutéranopie</li>	
			<li>Et l\'autre pour la tritanopie</li>	
		</ul>
		<br>
	<li><b>Thème à contraste élevé :</b> Augmentation du contraste pour permettre aux utilisateurs de distinguer plus facilement les différents éléments à l\'écran et éviter de s\'appuyer sur des schémas de couleurs pour transmettre l\'information. Il peut être utile aux utilisateurs souffrant de différentes pathologies, du daltonisme aux problèmes de basse vision.
</li>
</ul>
</div>',
	'UI:WelcomePopup:Message:320_04_PowerfulNotifications_AdminOnly:Title' => 'Des notifications évoluées',
	'UI:WelcomePopup:Message:320_04_PowerfulNotifications_AdminOnly:Description' => '<div>La Newsroom d\''.ITOP_APPLICATION_SHORT.' vous offre une nouvelle façon <a href="%1$s" target="_blank">d\'<b>automatiser</b> vos alertes en fonction d\'événements récurrents</a>, ce qui vous permet de définir facilement des règles qui vous conviennent.</div>
<div>Notre <b>tri des notifications basé sur la priorité</b> garantit que les messages importants sont affichés en premier, tandis que nos options de personnalisation des URL vous permettent de diriger les destinataires au bon endroit.</div>
<br>
<div>Grâce à la prise en charge de <b>plusieurs langues</b>, vous avez désormais un contrôle total sur l\'affichage de vos notifications.</div>
<br>
<div>Configurez-le dès aujourd\'hui et voyez à quel point votre processus d\'alerte peut être plus efficace !</div>',
	'UI:WelcomePopup:Message:324_01_SensitiveConfig_AdminOnly:Title' => 'Configuration sensible gérée par l\'administrateur système',
	'UI:WelcomePopup:Message:324_01_SensitiveConfig_AdminOnly:Description' => '<div>Les paramètres sensibles de la configuration (mots de passe, clés, certificats...) sont désormais stockés dans un fichier dédié, géré par l\'administrateur système.</div>
<br>
<div>Ils ne peuvent plus être consultés ni modifiés dans l\'<a href="%1$s">éditeur de configuration</a> :</div>
<div>%2$s</div>',
	'UI:WelcomePopup:Message:324_02_SensitiveConfigAvailable_AdminOnly:Title' => 'Administration séparée de la configuration sensible',
	'UI:WelcomePopup:Message:324_02_SensitiveConfigAvailable_AdminOnly:Description' => '<div>Les paramètres sensibles de la configuration (mots de passe, clés, certificats...) peuvent désormais être stockés dans un fichier dédié, géré par l\'administrateur système, en dehors de l\'<a href="%1$s">éditeur de configuration</a>.</div>
<br>
<div>Ce mode n\'est pas activé sur cette instance : la configuration fonctionne comme avant. Contactez votre administrateur système pour organiser la bascule.</div>',
]);
