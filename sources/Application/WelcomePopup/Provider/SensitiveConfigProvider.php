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
use Combodo\iTop\Core\Config\Sensitive\SensitiveParameters;
use Config;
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
	/** Dictionary entry of the label of the button leading to the documentation, shared by both messages */
	public const LEARN_MORE_DICT_CODE = 'UI:WelcomePopup:Message:325_SensitiveConfig:LearnMore';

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

		$sLearnMoreButton = static::MakeLearnMoreButtonHtml(Dict::S(static::LEARN_MORE_DICT_CODE));
		$sIllustrationUrl = utils::GetAbsoluteUrlAppRoot().'images/illustrations/undraw_safe.svg';
		if ($bStoreExists) {
			// Names only, never values
			$oConfig = MetaModel::GetConfig();
			$aKeys = $oConfig->GetSensitiveKeys();
			$aExcludedKeys = $oConfig->GetExcludedSensitiveKeys();
			$sKeys = static::MakeKeysHtml($aKeys, $aExcludedKeys, $oConfig->GetSensitiveKeysDescriptions(array_merge($aKeys, $aExcludedKeys)), $oConfig->GetLocallyAddedSensitiveKeys());

			return [
				MessageFactory::MakeForLeftTextsRightIllustrationAsSVGMarkup(
					static::MESSAGE_ID_ACTIVE,
					Dict::S('UI:WelcomePopup:Message:'.static::MESSAGE_ID_ACTIVE.':Title'),
					Dict::Format('UI:WelcomePopup:Message:'.static::MESSAGE_ID_ACTIVE.':Description', $sKeys, $sLearnMoreButton),
					$sIllustrationUrl
				),
			];
		}

		return [
			MessageFactory::MakeForLeftTextsRightIllustrationAsSVGMarkup(
				static::MESSAGE_ID_AVAILABLE,
				Dict::S('UI:WelcomePopup:Message:'.static::MESSAGE_ID_AVAILABLE.':Title'),
				Dict::Format('UI:WelcomePopup:Message:'.static::MESSAGE_ID_AVAILABLE.':Description', $sLearnMoreButton),
				$sIllustrationUrl
			),
		];
	}

	/**
	 * The parameters are listed in a scrollable container, so that a long list does not stretch the dialog.
	 * Also used by the configuration editor, so that both display the same list.
	 *
	 * @param string[] $aKeys parameter names (never values)
	 * @param string[] $aExcludedKeys parameters sensitive by default, declassified by the system administrator: listed with a mention
	 * @param array<string, string> $aDescriptions explanation of what the parameters do, by parameter name
	 * @param string[] $aAddedKeys parameters not sensitive by default, made sensitive by the system administrator: listed with a mention
	 * @param \Config|null $oConfig configuration telling the core parameters from the module ones (changed in 3.2.5 N°10293), null for the one of the application
	 * @param bool $bNativeTooltips (changed in 3.2.5 N°10293) set the tooltip of the badges as a title, for the pages that do not load the tooltips of the console
	 *
	 * @return string HTML
	 */
	public static function MakeKeysHtml(array $aKeys, array $aExcludedKeys = [], array $aDescriptions = [], array $aAddedKeys = [], ?Config $oConfig = null, bool $bNativeTooltips = false): string
	{
		$aItems = array_fill_keys($aKeys, false) + array_fill_keys($aExcludedKeys, true);
		ksort($aItems);
		$sExcludedLabel = utils::EscapeHtml(Dict::S('config-sensitive-excluded'));
		$sAddedLabel = utils::EscapeHtml(Dict::S('config-sensitive-added'));
		$sExcludedTooltip = utils::EscapeHtml(Dict::S('config-sensitive-excluded-tooltip'));
		$sAddedTooltip = utils::EscapeHtml(Dict::S('config-sensitive-added-tooltip'));
		$sExcludedAttributes = 'data-tooltip-content="'.$sExcludedTooltip.'"'.($bNativeTooltips ? ' title="'.$sExcludedTooltip.'"' : '');
		$sAddedAttributes = 'data-tooltip-content="'.$sAddedTooltip.'"'.($bNativeTooltips ? ' title="'.$sAddedTooltip.'"' : '');

		// Core parameters first, then the settings of each module
		$oConfig ??= MetaModel::GetConfig();
		$aSections = [];
		foreach ($aItems as $sKey => $bExcluded) {
			$sKey = (string)$sKey;
			$sSection = (str_contains($sKey, '.') && !$oConfig->IsProperty($sKey)) ? explode('.', $sKey, 2)[0] : '';
			$sName = '<span class="ibo-sensitive-config--key-name">'.utils::EscapeHtml($sKey).'</span>';
			if ($bExcluded) {
				$sName .= '<span class="ibo-sensitive-config--key-badge ibo-is-excluded" '.$sExcludedAttributes.'>'.$sExcludedLabel.'</span>';
			} elseif (in_array($sKey, $aAddedKeys, true)) {
				$sName .= '<span class="ibo-sensitive-config--key-badge ibo-is-added" '.$sAddedAttributes.'>'.$sAddedLabel.'</span>';
			}
			$sDescription = isset($aDescriptions[$sKey]) ? '<span class="ibo-sensitive-config--key-description">'.utils::EscapeHtml($aDescriptions[$sKey]).'</span>' : '';
			$aSections[$sSection] = ($aSections[$sSection] ?? '').'<li class="ibo-sensitive-config--key">'.$sName.$sDescription.'</li>';
		}
		ksort($aSections);

		$sSectionsHtml = '';
		foreach ($aSections as $sSection => $sItems) {
			$sSectionTitle = ($sSection === '') ? Dict::S('config-sensitive-section-core') : $sSection;
			$sSectionsHtml .= '<div class="ibo-sensitive-config--keys-section">'.utils::EscapeHtml($sSectionTitle).'</div>'
				.'<ul class="ibo-sensitive-config--keys">'.$sItems.'</ul>';
		}

		return '<div class="ibo-sensitive-config--keys-title">'.utils::EscapeHtml(Dict::S('config-sensitive-list-title')).'</div>'
			.'<div class="ibo-sensitive-config--keys-scroll">'.$sSectionsHtml.'</div>';
	}

	/**
	 * @param string $sLabel label of the button
	 *
	 * @return string HTML of a button opening the documentation of the sensitive configuration in a new tab
	 */
	public static function MakeLearnMoreButtonHtml(string $sLabel): string
	{
		return '<a class="ibo-button ibo-is-regular ibo-is-neutral ibo-sensitive-config--learn-more" href="'.utils::EscapeHtml(SensitiveParameters::GetDocumentationUrl()).'" target="_blank" rel="noopener noreferrer">'
			.'<span class="ibo-button--label">'.utils::EscapeHtml($sLabel).'</span></a>';
	}

	/**
	 * @return bool true if the current user can access the configuration editor, according to the rights of its menu
	 */
	protected function IsConfigEditorAllowed(): bool
	{
		return ApplicationMenu::IsMenuIdEnabled(static::CONFIG_EDITOR_MENU_ID);
	}
}
