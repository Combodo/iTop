<?php

/*
 * @copyright   Copyright (C) 2010-2024 Combodo SAS
 * @license     https://opensource.org/licenses/AGPL-3.0
 */
// UI elements
Dict::Add('PL PL', 'Polish', 'Polski', [
	'UI:WelcomePopup:Button:RemindLater' => 'Przypomnij później',
	'UI:WelcomePopup:Button:AcknowledgeAndNext' => 'Następny',
	'UI:WelcomePopup:Button:AcknowledgeAndClose' => 'Zamknij',
]);

// Message
Dict::Add('PL PL', 'Polish', 'Polski', [
	'UI:WelcomePopup:Message:320_01_Welcome:Title' => 'Witaj w '.ITOP_APPLICATION_SHORT.' 3.2',
	'UI:WelcomePopup:Message:320_01_Welcome:Description' => '<div>Gratulacje, trafiłeś do '.ITOP_APPLICATION.' '.ITOP_VERSION_NAME.'!</div>
<br>
<div>Z radością ogłaszamy tę nową wersję. </div>
<div>Oprócz wprowadzenia nowych funkcji, takich jak Newsroom, '.ITOP_APPLICATION_SHORT.' wersja 3.2 zawiera krytyczne poprawki bezpieczeństwa, zwiększoną dostępność i inne znaczące ulepszenia mające na celu zapewnienie stabilności i bezpieczeństwa.</div>
<br>
<div>Odkryj wszystkie ekscytujące nowe funkcje '.ITOP_APPLICATION_SHORT.' i bądź na bieżąco z ważnymi powiadomieniami dzięki naszemu nowemu wyskakującemu okienku powitalnemu!</div>
<div>Mamy nadzieję, że spodoba ci się ta wersja tak samo, jak nam podobało się jej wyobrażanie i tworzenie.</div>
<br>
<div>Dostosuj swoją aplikację '.ITOP_APPLICATION_SHORT.' w preferencjach dotyczących spersonalizowanych doświadczeń.</div>',
	'UI:WelcomePopup:Message:320_02_Newsroom:Title' => 'Przywitaj się z newsroomem',
	'UI:WelcomePopup:Message:320_02_Newsroom:Description' => '<div>Pożegnaj zaśmiecone skrzynki odbiorcze i przywitaj się ze spersonalizowanymi alertami <a href="%1$s" target="_blank">'.ITOP_APPLICATION_SHORT.'\'s Newsroom</a>!</div>
<div>Newsroom umożliwia łatwe zarządzanie powiadomieniami w ramach platformy, dzięki czemu możesz być na bieżąco z ważnymi aktualizacjami bez ciągłego sprawdzania poczty. Dzięki możliwości oznaczania wiadomości jako przeczytanych lub nieprzeczytanych oraz automatycznego usuwania starych powiadomień, masz pełną kontrolę nad swoimi powiadomieniami. </div>
<br>
<div>Wypróbuj już dziś i usprawnij swoje doświadczenie komunikacji w '.ITOP_APPLICATION_SHORT.'!</div>',
	'UI:WelcomePopup:Message:320_03_NotificationsCenter:Title' => 'Centrum powiadomień',
	'UI:WelcomePopup:Message:320_03_NotificationsCenter:Description' => '<div>Ponieważ wiemy, że Twoje zapotrzebowanie na informacje jest już maksymalne, możesz teraz łatwo wybrać sposób otrzymywania powiadomień – e-mailem, czatem, a nawet funkcją Newsroom</div>
<div>Nie chcesz otrzymywać określonego rodzaju alertów? Nie ma nic łatwiejszego dzięki zaawansowanym możliwościom dostosowywania, które zapewniają elastyczność dostosowywania wrażeń do Twoich potrzeb. </div>
<br>
<div>Uzyskaj dostęp do swojego centrum powiadomień poprzez newsroom lub poprzez swoje preferencje i unikaj przeciążenia informacjami we wszystkich kanałach komunikacji!</div>',
	'UI:WelcomePopup:Message:320_05_A11yThemes:Title' => 'Dostępność '.ITOP_APPLICATION_SHORT,
	'UI:WelcomePopup:Message:320_05_A11yThemes:Description' => '<div>Aby zapewnić dostępność'.ITOP_APPLICATION_SHORT.', nasz zespół pracował nad nowymi motywami zaplecza. Zgodny z WCAG, interfejs użytkownika skupia się na ułatwieniu użytkownikom z wadami wzroku korzystania z rozwiązania:
<ul>
	<li><b>Temat dla daltonistów:</b> Zaprojektowany, aby pomóc użytkownikom z daltonizmem, motyw ten dzieli się na dwa podtematy, aby dostosować się do konkretnych przypadków: </li>
		<ul>
			<li>Jeden przystosowany do protanopii i deuteranopii</li>	
			<li>I jeszcze jeden na tritanopię</li>	
		</ul>
		<br>
	<li><b>Motyw o wysokim kontraście:</b> Zwiększony kontrast, aby umożliwić użytkownikom łatwiejsze rozróżnienie pomiędzy różnymi elementami na ekranie i uniknąć polegania na schemacie kolorów w przekazywaniu informacji. Może być pomocny dla użytkowników z różnymi patologiami, od ślepoty barw po problemy ze wzrokiem.</li>
</ul>
</div>',
	'UI:WelcomePopup:Message:320_04_PowerfulNotifications_AdminOnly:Title' => 'Potężne powiadomienia',
	'UI:WelcomePopup:Message:320_04_PowerfulNotifications_AdminOnly:Description' => '<div>'.ITOP_APPLICATION_SHORT.' Newsroom oferuje nowy sposób <b>automatyzacji</b> alertów na podstawie powtarzających się zdarzeń, dzięki czemu możesz łatwo skonfigurować odpowiednie dla siebie reguły. </div>
<div>Nasze <b>sortowanie powiadomień oparte na priorytetach</b> gwarantuje, że ważne wiadomości będą wyświetlane jako pierwsze, a nasze opcje dostosowywania adresów URL pozwalają kierować odbiorców we właściwe miejsce. </div>
<br>
<div>Dzięki obsłudze <b>wielu języków</b> masz teraz pełną kontrolę nad wyświetlaniem powiadomień.</div>
<br>
<div>Skonfiguruj już dziś i przekonaj się, o ile efektywniejszy może być Twój proces alertów!</div>',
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
