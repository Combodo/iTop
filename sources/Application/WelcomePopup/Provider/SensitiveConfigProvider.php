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
 * @since 3.2.5 N°10293
 */
class SensitiveConfigProvider extends AbstractWelcomePopupExtension
{
	/** Menu of the configuration editor: its access rights may be customized */
	public const CONFIG_EDITOR_MENU_ID = 'ConfigEditor';
	public const MESSAGE_ID_ACTIVE = '325_01_SensitiveConfig_AdminOnly';
	public const MESSAGE_ID_AVAILABLE = '325_02_SensitiveConfigAvailable_AdminOnly';
	/** Number of parameters always displayed, the others are folded */
	public const VISIBLE_KEYS_COUNT = 5;

	/**
	 * @inheritDoc
	 */
	public function GetMessages(): array
	{
		if (!$this->IsConfigEditorAllowed()) {
			return [];
		}

		try {
			$bStoreExists = SensitiveConfigStore::ForEnvironment(utils::GetCurrentEnvironment())->Exists();
		} catch (ConfigException $e) {
			// Invalid location of the sensitive configuration: nothing reliable to tell the user
			ExceptionLog::LogException($e);
			return [];
		}

		$sConfigEditorUrl = utils::EscapeHtml(utils::GetAbsoluteUrlModulePage('itop-config', 'config.php'));
		$sIllustrationUrl = utils::GetAbsoluteUrlAppRoot().'images/illustrations/undraw_safe.svg';
		if ($bStoreExists) {
			// Names only, never values
			$aKeys = MetaModel::GetConfig()->GetSensitiveKeys();
			$sKeys = static::MakeKeysHtml($aKeys);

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
	 * The first parameters are listed, the others are folded in a scrollable list that the user can expand (no JavaScript needed)
	 *
	 * @param string[] $aKeys parameter names (never values)
	 *
	 * @return string HTML
	 */
	public static function MakeKeysHtml(array $aKeys): string
	{
		$fMakeList = static fn (array $aNames): string => '<ul class="ibo-welcome-popup--sensitive-keys">'
			.implode('', array_map(static fn (string $sKey): string => '<li>'.utils::EscapeHtml($sKey).'</li>', $aNames))
			.'</ul>';

		$aVisible = array_slice($aKeys, 0, static::VISIBLE_KEYS_COUNT);
		$aFolded = array_slice($aKeys, static::VISIBLE_KEYS_COUNT);
		$sHtml = $fMakeList($aVisible);
		if (count($aFolded) === 0) {
			return $sHtml;
		}

		$sPrefix = 'UI:WelcomePopup:Message:'.static::MESSAGE_ID_ACTIVE;

		return $sHtml
			.'<details class="ibo-welcome-popup--sensitive-keys-more"><summary>'
			.'<span class="ibo-welcome-popup--sensitive-keys-more-label">'.utils::EscapeHtml(Dict::Format($sPrefix.':ViewMore', count($aFolded))).'</span>'
			.'<span class="ibo-welcome-popup--sensitive-keys-less-label">'.utils::EscapeHtml(Dict::S($sPrefix.':ViewLess')).'</span>'
			.'</summary><div class="ibo-welcome-popup--sensitive-keys-scroll">'.$fMakeList($aFolded).'</div></details>';
	}

	/**
	 * @return bool true if the current user can access the configuration editor, according to the rights of its menu
	 */
	protected function IsConfigEditorAllowed(): bool
	{
		return ApplicationMenu::IsMenuIdEnabled(static::CONFIG_EDITOR_MENU_ID);
	}
}
