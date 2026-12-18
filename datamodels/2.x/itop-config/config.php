<?php

/*
 * @copyright   Copyright (C) 2010-2024 Combodo SAS
 * @license     http://opensource.org/licenses/AGPL-3.0
 */

use Combodo\iTop\Application\Http\HttpRequest;
use Combodo\iTop\Application\Http\HttpResponse;
use Combodo\iTop\Application\UI\Base\Component\Alert\Alert;
use Combodo\iTop\Application\UI\Base\Component\Alert\AlertUIBlockFactory;
use Combodo\iTop\Application\UI\Base\Component\Button\ButtonUIBlockFactory;
use Combodo\iTop\Application\UI\Base\Component\Form\Form;
use Combodo\iTop\Application\UI\Base\Component\Html\Html;
use Combodo\iTop\Application\UI\Base\Component\Input\InputUIBlockFactory;
use Combodo\iTop\Application\UI\Base\Component\Template\TemplateUIBlockFactory;
use Combodo\iTop\Application\UI\Base\Component\Title\TitleUIBlockFactory;
use Combodo\iTop\Application\UI\Base\Component\Toolbar\ToolbarSpacer\ToolbarSpacerUIBlockFactory;
use Combodo\iTop\Application\UI\Base\Component\Toolbar\ToolbarUIBlockFactory;
use Combodo\iTop\Application\UI\Base\Layout\UIContentBlock;
use Combodo\iTop\Application\WebPage\iTopWebPage;
use Combodo\iTop\Application\WebPage\JsonPage;
use Combodo\iTop\Config\Validator\iTopConfigAstValidator;
use Combodo\iTop\Config\Validator\iTopConfigSensitiveEnvValidator;
use Combodo\iTop\Config\Validator\iTopConfigSyntaxValidator;
use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigAdminNotifier;
use Combodo\iTop\Core\Config\Sensitive\SensitiveConfigStore;

require_once(APPROOT.'application/startup.inc.php');

const CONFIG_ERROR = 0;
const CONFIG_WARNING = 1;
const CONFIG_INFO = 2;

/**
 * @param $sContents
 * @param $oP
 *
 * @throws \Exception
 */
function TestConfig($sContents, $oP)
{
	/// 1- first check if there is no malicious code
	$oiTopConfigValidator = new iTopConfigAstValidator();
	$oiTopConfigValidator->Validate($sContents);

	/// 2 - only after we are sure that there is no malicious cade, we can perform a syntax check!
	$oiTopConfigValidator = new iTopConfigSyntaxValidator();
	$oiTopConfigValidator->Validate($sContents);
}

/**
 * @param $sSafeContent
 *
 * @return bool
 */
function DBPasswordInNewConfigIsOk($sSafeContent)
{
	$bIsWindows = (array_key_exists('WINDIR', $_SERVER) || array_key_exists('windir', $_SERVER));

	if ($bIsWindows && (preg_match("@'db_pwd' => '[^%!\"]+',@U", $sSafeContent) === 0)) {
		return false;
	}

	return true;
}

function CheckAsyncTasksRetryConfig(Config $oTempConfig, iTopWebPage $oP)
{
	$iWarnings = 0;
	foreach (get_declared_classes() as $sPHPClass) {
		$oRefClass = new ReflectionClass($sPHPClass);
		if ($oRefClass->isSubclassOf('AsyncTask') && !$oRefClass->isAbstract()) {
			$aMessages = AsyncTask::CheckRetryConfig($oTempConfig, $oRefClass->getName());

			if (count($aMessages) !== 0) {
				foreach ($aMessages as $sMessage) {
					$oAlert = AlertUIBlockFactory::MakeForWarning('', $sMessage);
					$oP->AddUiBlock($oAlert);
					$iWarnings++;
				}
			}
		}
	}

	return $iWarnings;
}

/**
 * @param \Exception $e
 * @param string $sErrorComplement HTML appended to error messages
 *
 * @return \Combodo\iTop\Application\UI\Base\Component\Alert\Alert
 * @since 3.2.5 N°10293 $sErrorComplement
 */
function GetAlertFromException(Exception $e, string $sErrorComplement = ''): Alert
{
	switch ($e->getCode()) {
		case CONFIG_WARNING:
			$oAlert = AlertUIBlockFactory::MakeForWarning('', $e->getMessage());
			break;
		case CONFIG_INFO:
			$oAlert = AlertUIBlockFactory::MakeForInformation('', $e->getMessage());
			break;
		case CONFIG_ERROR:
		default:
			$oAlert = AlertUIBlockFactory::MakeForDanger('', $e->getMessage().$sErrorComplement);
	}

	return $oAlert;
}

/**
 * @param string[] $aKeys parameter names (never values)
 *
 * @since 3.2.5 N°10293
 */
function FormatSensitiveKeys(array $aKeys): string
{
	return utils::EscapeHtml(implode(', ', $aKeys));
}

/**
 * @param string[] $aKeys parameter names (never values)
 *
 * @return string HTML list, one parameter per item
 * @since 3.2.5 N°10293
 */
function FormatSensitiveKeysAsList(array $aKeys): string
{
	return '<ul>'.implode('', array_map(static fn (string $sKey): string => '<li><code>'.utils::EscapeHtml($sKey).'</code></li>', $aKeys)).'</ul>';
}

/**
 * Content of the modal opened from the sensitive parameters button of the editor: purely informative
 *
 * @param string[] $aSensitiveKeys parameter names (never values)
 *
 * @since 3.2.5 N°10293
 */
function MakeSensitiveModalContent(array $aSensitiveKeys): UIContentBlock
{
	$oContent = new UIContentBlock();
	$oContent->AddSubBlock(new Html(
		'<p class="cfg-sensitive-modal-intro">'.Dict::S('config-sensitive-managed-by-sysadmin').'</p>'
		.'<div class="cfg-sensitive-modal-keys">'.FormatSensitiveKeysAsList($aSensitiveKeys).'</div>'
	));

	return $oContent;
}

/**
 * Warning displayed in the page when sensitive parameters need the attention of the system administrator,
 * with the way to notify the system administrator when possible
 *
 * @param string[] $aDeclassifiedKeys parameter names (never values)
 * @param string[] $aShadowedKeys
 * @param bool $bNotifiable whether the warning comes with a button to notify the system administrator
 *
 * @since 3.2.5 N°10293
 */
function MakeSensitiveWarning(array $aDeclassifiedKeys, array $aShadowedKeys, bool $bNotifiable): ?Alert
{
	$sEnvironment = utils::EscapeHtml(utils::GetCurrentEnvironment());
	$sWarnings = '';
	if (count($aShadowedKeys) > 0) {
		$sWarnings .= '<p>'.Dict::Format('config-sensitive-shadowed', FormatSensitiveKeys($aShadowedKeys), $sEnvironment).'</p>';
	}
	if (count($aDeclassifiedKeys) > 0) {
		$sWarnings .= '<p>'.Dict::Format('config-sensitive-declassified-in-store', FormatSensitiveKeys($aDeclassifiedKeys), $sEnvironment).'</p>';
	}
	if ($sWarnings === '') {
		return null;
	}

	$oWarning = AlertUIBlockFactory::MakeForWarning('', $sWarnings)
		->SetIsCollapsible(false)
		->SetIsClosable(false);
	if ($bNotifiable) {
		$oWarning->AddSubBlock(
			ButtonUIBlockFactory::MakeNeutral(Dict::S('config-sensitive-notify-button'), null, 'cfg-sensitive-notify-button')
				->SetIconClass('fas fa-envelope')
		);
	}

	return $oWarning;
}

/**
 * Ajax operation: send an email to the system administrator about the sensitive parameters the editor warns about.
 * Answers in JSON with the new transaction id to use for the next call, then stops the script.
 *
 * @since 3.2.5 N°10293
 */
function HandleSensitiveAdministratorNotification(): void
{
	$oJsonPage = new JsonPage();
	$oJsonPage->SetOutputDataOnly(true);

	try {
		HttpRequest::CheckAjaxEndpoint();
	} catch (SecurityException $e) {
		HttpResponse::SendTextPlainUnauthorizedResponseAndExit();
	}

	$sMessage = '';
	$bSuccess = false;
	$sTransactionId = utils::ReadPostedParam('transaction_id', '', utils::ENUM_SANITIZATION_FILTER_TRANSACTION_ID);
	if (!utils::IsTransactionValid($sTransactionId, true)) {
		$sMessage = Dict::S('config-sensitive-notify-failed');
	} elseif (MetaModel::GetConfig()->Get('demo_mode')) {
		$sMessage = Dict::S('config-not-allowed-in-demo');
	} elseif (MetaModel::GetModuleSetting('itop-config', 'config_editor', '') == 'disabled') {
		$sMessage = Dict::S('config-interactive-not-allowed');
	} else {
		$sEnvironment = utils::GetCurrentEnvironment();
		$oSensitiveStore = SensitiveConfigStore::ForEnvironment($sEnvironment);
		$aResult = $oSensitiveStore->Exists()
			? SensitiveConfigAdminNotifier::NotifyConfigurationWarnings(
				new Config(APPROOT.'conf/'.$sEnvironment.'/config-itop.php', true, $oSensitiveStore),
				$oSensitiveStore,
				$sEnvironment
			)
			: ['outcome' => SensitiveConfigAdminNotifier::OUTCOME_NOTHING_TO_REPORT, 'issues' => []];

		switch ($aResult['outcome']) {
			case SensitiveConfigAdminNotifier::OUTCOME_SENT:
				$bSuccess = true;
				$sMessage = Dict::S('config-sensitive-notify-sent');
				break;
			case SensitiveConfigAdminNotifier::OUTCOME_NO_RECIPIENT:
				$sMessage = Dict::S('config-sensitive-notify-no-recipient');
				break;
			case SensitiveConfigAdminNotifier::OUTCOME_NOTHING_TO_REPORT:
				$sMessage = Dict::S('config-sensitive-notify-nothing');
				break;
			default:
				IssueLog::Warning('Config editor: the system administrator could not be notified about the sensitive parameters', LogChannels::CONSOLE, ['issues' => $aResult['issues']]);
				$sMessage = Dict::S('config-sensitive-notify-failed');
		}
	}

	$oJsonPage->SetData([
		'success' => $bSuccess,
		'message' => $sMessage,
		'transaction_id' => utils::GetNewTransactionId(),
	]);
	$oJsonPage->output();
	exit;
}

/////////////////////////////////////////////////////////////////////
// Main program
//
LoginWebPage::DoLogin(); // Check user rights and prompt if needed
ApplicationMenu::CheckMenuIdEnabled('ConfigEditor');

if (utils::ReadPostedParam('operation', '', utils::ENUM_SANITIZATION_FILTER_OPERATION) === 'notify_sensitive_administrator') {
	HandleSensitiveAdministratorNotification();
}

//$sOperation = utils::ReadParam('operation', 'menu');
//$oAppContext = new ApplicationContext();

$oP = new iTopWebPage(Dict::S('config-edit-title'));
$oP->set_base(utils::GetAbsoluteUrlAppRoot().'pages/');
$sAceDir = 'node_modules/ace-builds/src-min/';
$oP->LinkScriptFromAppRoot($sAceDir.'ace.js');
$oP->LinkScriptFromAppRoot($sAceDir.'mode-php.js');
$oP->LinkScriptFromAppRoot($sAceDir.'theme-eclipse.js');
$oP->LinkScriptFromAppRoot($sAceDir.'ext-searchbox.js');

try {
	$sOperation = utils::ReadParam('operation', '');
	$oP->AddUiBlock(TitleUIBlockFactory::MakeForPage(Dict::S('config-edit-title')));

	if (MetaModel::GetConfig()->Get('demo_mode')) {
		throw new Exception(Dict::S('config-not-allowed-in-demo'), CONFIG_INFO);
	}

	if (MetaModel::GetModuleSetting('itop-config', 'config_editor', '') == 'disabled') {
		throw new Exception(Dict::S('config-interactive-not-allowed'), CONFIG_WARNING);
	}

	$sConfigFile = APPROOT.'conf/'.utils::GetCurrentEnvironment().'/config-itop.php';

	$sConfigContent = file_get_contents($sConfigFile);
	$sConfigChecksum = md5($sConfigContent);
	$sConfig = str_replace("\r\n", "\n", $sConfigContent);

	// N°10293: sensitive parameters are managed by the system administrator, outside of this editor
	$oSensitiveStore = SensitiveConfigStore::ForEnvironment(utils::GetCurrentEnvironment());
	$bSensitiveStoreExists = $oSensitiveStore->Exists();
	$aShadowedKeys = [];
	$aSensitiveKeys = [];
	$aDeclassifiedKeys = [];
	$bSensitiveAdminEmailKnown = false;
	if ($bSensitiveStoreExists) {
		$oCurrentConfig = new Config($sConfigFile, true, $oSensitiveStore);
		$aSensitiveKeys = $oCurrentConfig->GetSensitiveKeys();
		$aDeclassifiedKeys = $oCurrentConfig->GetDeclassifiedKeysInSensitiveStore();
		// Still in the file: shown in the editor and kept when saving, so that no value is lost before they are moved
		$aShadowedKeys = $oCurrentConfig->GetShadowedSensitiveKeys();
		// The system administrator can be warned by email only when at least one address is recorded
		$oSensitiveParameters = $oCurrentConfig->GetSensitiveParameters();
		$bSensitiveAdminEmailKnown = ($oSensitiveParameters !== null) && ($oSensitiveParameters->GetAdminEmails() !== []);
	}
	$sOriginalConfig = $sConfig;

	if (!empty($sOperation)) {
		$sConfig = utils::ReadParam('new_config', '', false, 'raw_data');
	}

	try {
		if ($sOperation == 'revert') {
			throw new Exception(Dict::S('config-reverted'), CONFIG_WARNING);
		}

		if ($sOperation == 'save') {
			$sTransactionId = utils::ReadParam('transaction_id', '', false, 'transaction_id');
			if (!utils::IsTransactionValid($sTransactionId, true)) {
				throw new Exception(Dict::S('config-error-transaction'), CONFIG_ERROR);
			}

			$sChecksum = utils::ReadParam('checksum');
			if ($sChecksum !== $sConfigChecksum) {
				throw new Exception(Dict::S('config-error-file-changed'), CONFIG_ERROR);
			}

			if ($sConfig === $sOriginalConfig) {
				throw new Exception(Dict::S('config-no-change'), CONFIG_INFO);
			}
			TestConfig($sConfig, $oP); // throws exceptions

			$sTmpFile = tempnam(SetupUtils::GetTmpDir(), 'itop-cfg-');
			// Don't write the file as-is since it would allow to inject any kind of PHP code.
			// Instead, write the interpreted version of the file
			// Note:
			// The actual raw PHP code will anyhow be interpreted exactly twice: once in TestConfig() above
			// and a second time during the load of the Config object below.
			// If you are really concerned about an iTop administrator crafting some malicious
			// PHP code inside the config file, then turn off the interactive configuration
			// editor by adding the configuration parameter:
			// 'itop-config' => array(
			//     'config_editor' => 'disabled',
			// )
			file_put_contents($sTmpFile, $sConfig);
			try {
				$bReadsProtectedEnv = false;
				if ($bSensitiveStoreExists) {
					// N°10293: never let the editor read the variables carrying secrets (checked before any placeholder resolution)
					$oEnvValidator = new iTopConfigSensitiveEnvValidator($oSensitiveStore->GetPlaceholderVariableNames());
					$bReadsProtectedEnv = $oEnvValidator->Check($sConfig, $sTmpFile);
				}
				// N°10293: the temporary file is explicitly bound to the sensitive store of the current environment
				$oTempConfig = $bReadsProtectedEnv ? null : new Config($sTmpFile, true, $bSensitiveStoreExists ? $oSensitiveStore : null);
			} finally {
				@unlink($sTmpFile);
			}
			if ($bReadsProtectedEnv) {
				IssueLog::Warning('Config editor: attempt to read protected environment variables refused', LogChannels::SECURITY, [
					'user' => UserRights::GetUserId() ? UserRights::GetUser() : '',
				]);
				throw new Exception(Dict::S('config-sensitive-env-refused'), CONFIG_ERROR);
			}
			// Sensitive parameters already in the file are kept, but none can be added here
			$aSubmittedSensitiveKeys = array_values(array_diff($oTempConfig->GetShadowedSensitiveKeys(), $aShadowedKeys));
			if (count($aSubmittedSensitiveKeys) > 0) {
				IssueLog::Warning('Config editor: attempt to write sensitive parameters refused', LogChannels::SECURITY, [
					'user' => UserRights::GetUserId() ? UserRights::GetUser() : '',
					'keys' => $aSubmittedSensitiveKeys,
				]);
				throw new Exception(Dict::Format('config-sensitive-write-refused', FormatSensitiveKeys($aSubmittedSensitiveKeys)), CONFIG_ERROR);
			}
			$oTempConfig->PreserveShadowedSensitiveKeys($aShadowedKeys);
			@chmod($sConfigFile, 0770); // Allow overwriting the file
			try {
				$oTempConfig->WriteToFile($sConfigFile);
			} finally {
				@chmod($sConfigFile, 0440); // Read-only, even when the write fails
			}

			// N°10293: with the sensitive store, db_pwd is not in the config file
			if ($bSensitiveStoreExists || DBPasswordInNewConfigIsOk($sConfig)) {
				$oAlert = AlertUIBlockFactory::MakeForSuccess('', Dict::S('config-saved'));
			} else {
				$oAlert = AlertUIBlockFactory::MakeForInformation('', Dict::S('config-saved-warning-db-password'));
			}
			$oP->AddUiBlock($oAlert);

			$iWarnings = CheckAsyncTasksRetryConfig($oTempConfig, $oP);

			// Read the config from disk after save
			$sConfigContent = file_get_contents($sConfigFile);
			$sConfigChecksum = md5($sConfigContent);
			$sConfig = str_replace("\r\n", "\n", $sConfigContent);
			$sOriginalConfig = $sConfig;
			if ($bSensitiveStoreExists) {
				$aShadowedKeys = (new Config($sConfigFile, true, $oSensitiveStore))->GetShadowedSensitiveKeys();
			}
		}
	} catch (Exception $e) {
		// N°10293: remind that sensitive parameters are set elsewhere, without disclosing the location
		$oAlert = GetAlertFromException($e, $bSensitiveStoreExists ? '<br>'.Dict::S('config-sensitive-separate-file') : '');
		$oP->AddUiBlock($oAlert);
	}

	// (remove EscapeHtml)  N°5914 - Wrong encoding in modules configuration editor
	$oP->AddUiBlock(new Html('<p>'.Dict::S('config-edit-intro').'</p>'));
	$bSensitiveNotifiable = $bSensitiveAdminEmailKnown && ((count($aShadowedKeys) > 0) || (count($aDeclassifiedKeys) > 0));
	$oSensitiveWarning = MakeSensitiveWarning($aDeclassifiedKeys, $aShadowedKeys, $bSensitiveNotifiable);
	if ($oSensitiveWarning !== null) {
		$oP->AddUiBlock($oSensitiveWarning);
	}

	$oForm = new Form();
	$oForm->AddSubBlock(InputUIBlockFactory::MakeForHidden('operation', 'save', 'operation'));
	$oForm->AddSubBlock(InputUIBlockFactory::MakeForHidden('transaction_id', utils::GetNewTransactionId()));
	$oForm->AddSubBlock(InputUIBlockFactory::MakeForHidden('checksum', $sConfigChecksum));

	$oButtonsToolbar = ToolbarUIBlockFactory::MakeStandard(null, ['cfg-buttons-toolbar']);

	//--- Cancel button
	$oCancelButton = ButtonUIBlockFactory::MakeForCancel(Dict::S('config-cancel'), 'cancel_button', null, true, 'cancel_button');
	$oCancelButton->SetOnClickJsCode("return ResetConfig();");
	$oButtonsToolbar->AddSubBlock($oCancelButton);

	//--- Submit button
	$oSubmitButton = ButtonUIBlockFactory::MakeForPrimaryAction(Dict::S('config-apply'), null, Dict::S('config-apply'), true, 'submit_button');
	$oButtonsToolbar->AddSubBlock($oSubmitButton);

	//--- N°10293: button opening the information about the sensitive parameters
	$sSensitiveButtonId = null;
	if ($bSensitiveStoreExists) {
		$oSensitiveButton = ButtonUIBlockFactory::MakeNeutral(Dict::S('config-sensitive-label'), 'sensitive_button', 'cfg-sensitive-button');
		$oSensitiveButton->SetIconClass('fas fa-lock');
		$sSensitiveButtonId = $oSensitiveButton->GetId();
		// Pushed to the right of the screen, away from the buttons acting on the configuration
		$oButtonsToolbar->AddSubBlock(ToolbarSpacerUIBlockFactory::MakeStandard());
		$oButtonsToolbar->AddSubBlock($oSensitiveButton);
	}
	$oForm->AddSubBlock($oButtonsToolbar);

	//--- Config editor
	$oForm->AddSubBlock(InputUIBlockFactory::MakeForHidden('prev_config', $sOriginalConfig, 'prev_config'));
	$oForm->AddSubBlock(InputUIBlockFactory::MakeForHidden('new_config', $sOriginalConfig));
	$oForm->AddHtml('<div id="new_config" style="position: relative; min-height: 200px; margin-top: 1em;"></div>');
	$oP->AddUiBlock($oForm);
	if ($bSensitiveStoreExists) {
		$oP->AddUiBlock(TemplateUIBlockFactory::MakeForBlock('cfg-sensitive-modal-content', MakeSensitiveModalContent($aSensitiveKeys)));
	}

	$oP->add_script(
		<<<'JS'
var EditorUtils = (function() {
	var STORAGE_RANGE_KEY = 'cfgEditorRange';
	var STORAGE_LINE_KEY = 'cfgEditorFirstline';
	var _editorSavedRange = null;
	var _editorSavedFirstLine = null;
	
	var saveEditorDisplay = function(editor) {
		_initObjectValues(editor);
		_persistObjectValues();
	};
	
	var _initObjectValues = function(editor) {
		_editorSavedRange = editor.getSelectionRange();
		_editorSavedFirstLine = editor.renderer.getFirstVisibleRow();
	};
	
	var _persistObjectValues = function() {
		sessionStorage.setItem(EditorUtils.STORAGE_RANGE_KEY, JSON.stringify(_editorSavedRange));
		sessionStorage.setItem(EditorUtils.STORAGE_LINE_KEY, _editorSavedFirstLine);
	};
	
	var restoreEditorDisplay = function(editor) {
		_restoreObjectValues();
		_setEditorDisplay(editor);
	};
	
	var _restoreObjectValues = function() {
		if ((sessionStorage.getItem(STORAGE_RANGE_KEY) == null) 
			|| (sessionStorage.getItem(STORAGE_LINE_KEY) == null)) {
			return;
		}
		
		_editorSavedRange = JSON.parse(sessionStorage.getItem(EditorUtils.STORAGE_RANGE_KEY));
		_editorSavedFirstLine = sessionStorage.getItem(EditorUtils.STORAGE_LINE_KEY);
		sessionStorage.removeItem(STORAGE_RANGE_KEY);
		sessionStorage.removeItem(STORAGE_LINE_KEY);
	};
	
	var _setEditorDisplay = function(editor) {
		if ((_editorSavedRange == null) || (_editorSavedFirstLine == null)) {
			return;
		}

		editor.selection.setRange(_editorSavedRange);
		editor.renderer.scrollToRow(_editorSavedFirstLine);
	};
	
	var getEditorForm = function(editor) {
        var editorContainer = $(editor.container);
        return editorContainer.closest("form");
	};
	
	var updateConfigEditorButtonState = function(editor) {
	    var isSameContent = (editor.getValue() == $('#prev_config').val());
	    var hasNoError = $.isEmptyObject(editor.getSession().getAnnotations());
	    $('#cancel_button').prop('disabled', isSameContent);
	    $('#submit_button').prop('disabled', isSameContent || !hasNoError);
	};
	
	// N°10293: warning icon on the lines of the sensitive parameters that are still in the file
	var highlightSensitiveLines = function(editor, aKeys) {
		var oSession = editor.getSession();
		var Range = ace.require('ace/range').Range;
		var aDecorated = [];
		var aMarkers = [];
		var refresh = function() {
			aDecorated.forEach(function(iRow) {
				oSession.removeGutterDecoration(iRow, 'cfg-sensitive-line');
			});
			aMarkers.forEach(function(iMarker) {
				oSession.removeMarker(iMarker);
			});
			aDecorated = [];
			aMarkers = [];
			var sSection = '';
			var sModule = '';
			oSession.getDocument().getAllLines().forEach(function(sLine, iRow) {
				var aMatch;
				if ((aMatch = /^\$(MySettings|MyModuleSettings|MyModules)\b/.exec(sLine)) !== null) {
					sSection = aMatch[1];
					sModule = '';
					return;
				}
				var sId = null;
				if (sSection === 'MySettings') {
					aMatch = /^\s*['"]([^'"]+)['"]\s*=>/.exec(sLine);
					sId = aMatch ? aMatch[1] : null;
				} else if (sSection === 'MyModuleSettings') {
					if ((aMatch = /^\t['"]([^'"]+)['"]\s*=>\s*array/.exec(sLine)) !== null) {
						sModule = aMatch[1];
					} else if ((aMatch = /^\t\t['"]([^'"]+)['"]\s*=>/.exec(sLine)) !== null) {
						sId = sModule + '.' + aMatch[1];
					}
				}
				if (sId !== null && aKeys.indexOf(sId) !== -1) {
					oSession.addGutterDecoration(iRow, 'cfg-sensitive-line');
					aDecorated.push(iRow);
					aMarkers.push(oSession.addMarker(new Range(iRow, 0, iRow, 1), 'cfg-sensitive-marker', 'fullLine'));
				}
			});
		};
		refresh();
		oSession.on('change', refresh);
	};

	return {
		highlightSensitiveLines : highlightSensitiveLines,
		STORAGE_RANGE_KEY: STORAGE_RANGE_KEY,
		STORAGE_LINE_KEY : STORAGE_LINE_KEY,
		saveEditorDisplay : saveEditorDisplay,
		restoreEditorDisplay : restoreEditorDisplay,
		getEditorForm : getEditorForm,
		updateConfigEditorButtonState : updateConfigEditorButtonState
	};
})();
JS
	);
	$oP->add_ready_script(
		<<<'JS'
var editor = ace.edit("new_config");

var ResizeConfigEditor = function() {
	var iAvailableHeight = window.innerHeight - editor.container.getBoundingClientRect().top;
	$(editor.container).height(Math.max(200, iAvailableHeight));
	editor.resize();
};
ResizeConfigEditor();
$(window).on('resize', ResizeConfigEditor);

var configurationSource = $('input[name="new_config"]');
editor.getSession().setValue(configurationSource.val());

editor.getSession().on('change', function()
{
  configurationSource.val(editor.getSession().getValue());
  EditorUtils.updateConfigEditorButtonState(editor);
});
editor.getSession().on("changeAnnotation", function()
{
  EditorUtils.updateConfigEditorButtonState(editor);
});

editor.setTheme("ace/theme/eclipse");
editor.getSession().setMode("ace/mode/php");
editor.commands.addCommand({
    name: 'save',
    bindKey: {win: "Ctrl-S", "mac": "Cmd-S"},
    exec: function(editor) {
        var editorForm = EditorUtils.getEditorForm(editor);
        var submitButton = $('#submit_button');
        
        if (submitButton.is(":enabled")) {
            editorForm.submit();
        }
    }
});


var editorForm = EditorUtils.getEditorForm(editor);
editorForm.on('submit', function() {
	EditorUtils.saveEditorDisplay(editor);
});


EditorUtils.restoreEditorDisplay(editor);
editor.focus();
JS
	);
	$oP->add_style(
		<<<'CSS'
.cfg-buttons-toolbar {
	gap: 0.5rem;
}
.cfg-sensitive-modal-intro {
	margin-bottom: 1rem;
}
.cfg-sensitive-modal-keys {
	max-height: 30vh;
	overflow-y: auto;
	margin-bottom: 1rem;
}
#cfg-sensitive-notify-button {
	margin-top: 0.5rem;
}
CSS
	);
	if ($bSensitiveStoreExists) {
		$iJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
		$sSensitiveButtonSelector = json_encode('#'.$sSensitiveButtonId, $iJsonFlags);
		$sSensitiveModalTitle = json_encode(Dict::S('config-sensitive-managed-by-sysadmin-title'), $iJsonFlags);
		$sSensitiveModalClose = json_encode(Dict::S('UI:Button:Close'), $iJsonFlags);
		if ($bSensitiveNotifiable) {
			// The transaction id is dedicated to this operation: the one of the form must stay valid for saving the configuration
			$sNotifyUrl = json_encode(utils::GetAbsoluteUrlModulePage('itop-config', 'config.php'), $iJsonFlags);
			$sNotifyTransactionId = json_encode(utils::GetNewTransactionId(), $iJsonFlags);
			$sNotifyFailedMessage = json_encode(Dict::S('config-sensitive-notify-failed'), $iJsonFlags);
			$oP->add_script(
				<<<JS
var sSensitiveNotifyTransactionId = $sNotifyTransactionId;
function NotifySensitiveAdministrator(\$oButton) {
	\$oButton.prop('disabled', true);
	\$.post($sNotifyUrl, {operation: 'notify_sensitive_administrator', transaction_id: sSensitiveNotifyTransactionId}, null, 'json')
		.done(function(oResponse) {
			sSensitiveNotifyTransactionId = oResponse.transaction_id;
			if (oResponse.success) {
				CombodoToast.OpenSuccessToast(oResponse.message);
			} else {
				CombodoToast.OpenErrorToast(oResponse.message);
				\$oButton.prop('disabled', false);
			}
		})
		.fail(function() {
			CombodoToast.OpenErrorToast($sNotifyFailedMessage);
			\$oButton.prop('disabled', false);
		});
}
JS
			);
			$oP->add_ready_script(
				<<<'JS'
$('#cfg-sensitive-notify-button').on('click', function(oEvent) {
	oEvent.preventDefault();
	NotifySensitiveAdministrator($(this));
});
JS
			);
		}
		$oP->add_ready_script(
			<<<JS
$($sSensitiveButtonSelector).on('click', function(oEvent) {
	oEvent.preventDefault();
	CombodoModal.OpenModal({
		title: $sSensitiveModalTitle,
		content: $('#cfg-sensitive-modal-content').html(),
		size: 'md',
		extra_options: {
			callback_on_modal_close: function() {
				$(this).dialog('destroy');
			}
		},
		buttons: {
			close: {
				text: $sSensitiveModalClose,
				classes: ['ibo-is-regular', 'ibo-is-neutral'],
				callback_on_click: function() {
					$(this).dialog('close');
				}
			}
		}
	});
});
JS
		);
	}
	if (count($aShadowedKeys) > 0) {
		$oP->add_style(
			<<<'CSS'
.ace_gutter-cell.cfg-sensitive-line {
	color: #b45309;
	font-weight: bold;
}
.ace_gutter-cell.cfg-sensitive-line::before {
	content: "\f071";
	font-family: "Font Awesome 5 Free";
	font-weight: 900;
	position: absolute;
	left: 3px;
}
.cfg-sensitive-marker {
	position: absolute;
	background: rgba(245, 158, 11, 0.18);
}
CSS
		);
		$sShadowedKeysJson = json_encode($aShadowedKeys, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
		$oP->add_ready_script(
			<<<JS
EditorUtils.highlightSensitiveLines(editor, $sShadowedKeysJson);
JS
		);
	}

	$sConfirmCancel = addslashes(Dict::S('config-confirm-cancel'));
	$oP->add_script(
		<<<JS
function ResetConfig()
{
	$("#operation").attr('value', 'revert');
	if (confirm('$sConfirmCancel'))
	{
		$('input[name="new_config"]').val(prevConfig.val());
		return true;
	}
	return false;
}
JS
	);
} catch (Exception $e) {
	$oAlert = GetAlertFromException($e);
	$oP->AddUiBlock($oAlert);
}

$oP->output();
