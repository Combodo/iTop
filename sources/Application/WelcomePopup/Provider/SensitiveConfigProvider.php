<?php

/*
 * @copyright   Copyright (C) 2010-2026 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

namespace Combodo\iTop\Application\WelcomePopup\Provider;

use AbstractWelcomePopupExtension;
use ApplicationMenu;
use Combodo\iTop\Application\WelcomePopup\MessageFactory;
use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;
use ConfigException;
use Dict;
use ExceptionLog;
use MetaModel;
use utils;

/**
 * Inform the users allowed to use the configuration editor about the separate administration of sensitive configuration
 *
 * @since 3.2.4 N°10293
 */
class SensitiveConfigProvider extends AbstractWelcomePopupExtension
{
	/** Menu of the configuration editor: its access rights may be customized */
	public const CONFIG_EDITOR_MENU_ID = 'ConfigEditor';
	public const MESSAGE_ID_ACTIVE = '324_01_SensitiveConfig_AdminOnly';
	public const MESSAGE_ID_AVAILABLE = '324_02_SensitiveConfigAvailable_AdminOnly';

	/**
	 * @inheritDoc
	 * @since 3.2.4 N°10293
	 */
	public function GetMessages(): array
	{
		if (!$this->IsConfigEditorAllowed()) {
			return [];
		}

		try {
			$bIsActive = SensitiveConfigStore::ForEnvironment(utils::GetCurrentEnvironment())->IsActive();
		} catch (ConfigException $e) {
			// Invalid location of the sensitive configuration: nothing reliable to tell the user
			ExceptionLog::LogException($e);
			return [];
		}

		$sConfigEditorUrl = utils::EscapeHtml(utils::GetAbsoluteUrlModulePage('itop-config', 'config.php'));
		$sIllustrationUrl = utils::GetAbsoluteUrlAppRoot().'images/illustrations/undraw_active_support.svg';
		if ($bIsActive) {
			// Names only, never values
			$aKeys = MetaModel::GetConfig()->GetSensitiveKeys();
			$sKeys = implode('<br>', array_map(static fn (string $sKey): string => utils::EscapeHtml($sKey), $aKeys));

			return [
				MessageFactory::MakeForLeftTextsRightIllustrationAsSVGMarkup(
					static::MESSAGE_ID_ACTIVE,
					Dict::S('UI:WelcomePopup:Message:'.static::MESSAGE_ID_ACTIVE.':Title'),
					Dict::Format('UI:WelcomePopup:Message:'.static::MESSAGE_ID_ACTIVE.':Description', $sConfigEditorUrl, $sKeys),
					$sIllustrationUrl
				),
			];
		}

		return [
			MessageFactory::MakeForLeftTextsRightIllustrationAsSVGMarkup(
				static::MESSAGE_ID_AVAILABLE,
				Dict::S('UI:WelcomePopup:Message:'.static::MESSAGE_ID_AVAILABLE.':Title'),
				Dict::Format('UI:WelcomePopup:Message:'.static::MESSAGE_ID_AVAILABLE.':Description', $sConfigEditorUrl),
				$sIllustrationUrl
			),
		];
	}

	/**
	 * @return bool true if the current user can access the configuration editor, according to the rights of its menu
	 * @since 3.2.4 N°10293
	 */
	protected function IsConfigEditorAllowed(): bool
	{
		return ApplicationMenu::IsMenuIdEnabled(static::CONFIG_EDITOR_MENU_ID);
	}
}
