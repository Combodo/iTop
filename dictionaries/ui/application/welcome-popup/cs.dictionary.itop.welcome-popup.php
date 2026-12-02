<?php

/*
 * @copyright   Copyright (C) 2010-2024 Combodo SAS
 * @license     https://opensource.org/licenses/AGPL-3.0
 */
// UI elements
Dict::Add('CS CZ', 'Czech', 'Čeština', [
	'UI:WelcomePopup:Button:RemindLater' => 'Připomenout později',
	'UI:WelcomePopup:Button:AcknowledgeAndNext' => 'Další',
	'UI:WelcomePopup:Button:AcknowledgeAndClose' => 'Zavřít',
]);

// Message
Dict::Add('CS CZ', 'Czech', 'Čeština', [
	'UI:WelcomePopup:Message:320_01_Welcome:Title' => 'Vítejte v '.ITOP_APPLICATION_SHORT.' 3.2',
	'UI:WelcomePopup:Message:320_01_Welcome:Description' => '<div>Gratulujeme, přistáli jste do '.ITOP_APPLICATION.' '.ITOP_VERSION_NAME.'!</div>
<br>
<div>Jsme rádi, že vám můžeme představit tuto novou verzi. </div>
<div>Kromě nových funkcionalit, jako je např. Newsroom, '.ITOP_APPLICATION_SHORT.' obsahuje verze 3.2 bezpečnostní opravy, lepší přístupnost a další významná vylepšení zaměřená na zajištění stability a bezpečnosti.</div>
<br>
<div>Objevte všechny '.ITOP_APPLICATION_SHORT.' vzrušující nové funkce a zůstaňte informováni o důležitých oznámeních a aktualizacích prostřednictvím nového vyskakovacího okna na uvítanou!</div>
<div>Doufáme, že se vám tato verze bude líbit stejně, jako se nám líbila její tvorba.</div>
<br>
<div>Přizpůsobte si svoje předvolby '.ITOP_APPLICATION_SHORT.' a získejte tak individuální zážitek.</div>',
	'UI:WelcomePopup:Message:320_02_Newsroom:Title' => 'Say "Hello" to the newsroom~~',
	'UI:WelcomePopup:Message:320_02_Newsroom:Description' => '<div>Say goodbye to cluttered inboxes and hello to personalized alerts with <a href="%1$s" target="_blank">'.ITOP_APPLICATION_SHORT.'\'s Newsroom</a>!</div>
<div>Newsroom allows you to easily manage notifications within the platform, so you can stay on top of important updates without constantly checking your email. With the ability to mark messages as read or unread, and automatically delete old notifications, you have complete control over your notifications. </div>
<br>
<div>Try it out today and streamline your '.ITOP_APPLICATION_SHORT.'\'s communication experience!</div>~~',
	'UI:WelcomePopup:Message:320_03_NotificationsCenter:Title' => 'Centrum notifikací',
	'UI:WelcomePopup:Message:320_03_NotificationsCenter:Description' => '<div>As we know your information intake is already at its max, you can now easily choose how you receive your notifications - via email, chat, or even the Newsroom feature</div>
<div>You don\'t want to receive a certain type of alerts? Nothing easier with these advanced customization capabilities giving you the flexibility to tailor your experience to your needs. </div>
<br>
<div>Access your <a href="%1$s" target="_blank">notifications center</a> through the newsroom or through your preferences and avoid information overload on all your communication channels!</div>~~',
	'UI:WelcomePopup:Message:320_05_A11yThemes:Title' => 'Accessibility for '.ITOP_APPLICATION_SHORT.'\'s UI~~',
	'UI:WelcomePopup:Message:320_05_A11yThemes:Description' => '<div>To ensure '.ITOP_APPLICATION_SHORT.'\'s accessibility, our team has been working on <a href="%1$s" target="_blank">new back-office themes</a>. WCAG compliants, those UI focus on making it easier for users with visual impairments to use the solution:
<ul>
	<li><b>Color-blind theme:</b> Designed to help users with colorblindness, this theme actually breaks down in two sub-themes to adapt to specific cases: </li>
		<ul>
			<li>One adapted to protanopia and deuteranopia</li>	
			<li>And another one for tritanopia</li>	
		</ul>
		<br>
	<li><b>High-contrast theme:</b> Increased contrast to allow users an easier distinction between different elements on screen and avoid to rely on color schema to convey information. It can be helpful for users with different pathology from colorblindness to low vision issues.</li>
</ul>
</div>~~',
	'UI:WelcomePopup:Message:320_04_PowerfulNotifications_AdminOnly:Title' => 'Powerful notifications~~',
	'UI:WelcomePopup:Message:320_04_PowerfulNotifications_AdminOnly:Description' => '<div>'.ITOP_APPLICATION_SHORT.'\'s Newsroom gives you a new way to <a href="%1$s" target="_blank"><b>automate</b> your alerts based on events</a> with recurrence, so you can easily set up rules that work for you. </div>
<div>Our <b>priority-based notifications sorting</b> ensures that important messages are displayed first, while our URL customization options allow you to direct recipients to the right place. </div>
<br>
<div>With support for <b>multiple languages</b>, you have now complete control over your notifications display.</div>
<br>
<div>Configure it today and see how much more efficient your alerts process can be!</div>~~',
	'UI:WelcomePopup:Message:324_01_SensitiveConfig_AdminOnly:Title' => 'Sensitive configuration managed by the system administrator~~',
	'UI:WelcomePopup:Message:324_01_SensitiveConfig_AdminOnly:Description' => '<div>The sensitive parameters of the configuration (passwords, keys, certificates...) are now stored in a dedicated file managed by the system administrator.</div>
<br>
<div>They can no longer be viewed nor modified in the <a href="%1$s">configuration editor</a>:</div>
<div>%2$s</div>~~',
	'UI:WelcomePopup:Message:324_02_SensitiveConfigAvailable_AdminOnly:Title' => 'Separate administration of sensitive configuration~~',
	'UI:WelcomePopup:Message:324_02_SensitiveConfigAvailable_AdminOnly:Description' => '<div>The sensitive parameters of the configuration (passwords, keys, certificates...) can now be stored in a dedicated file managed by the system administrator, outside of the <a href="%1$s">configuration editor</a>.</div>
<br>
<div>This mode is not enabled on this instance: the configuration behaves as before. Contact your system administrator to organize the switch.</div>~~',
]);
