<?php
/**
 * CapCaptchaPlugin for phplist.
 *
 * This file is a part of CapCaptchaPlugin.
 *
 * @author    Chris Max Corns
 * @copyright 2026 Chris Max Corns
 * @license   http://www.gnu.org/licenses/gpl.html GNU General Public License, Version 3
 *
 * @see       https://trycap.dev/
 */
use phpList\plugin\Common\Logger;
use phpList\plugin\Common\StringStream;

/**
 * This class registers the plugin with phplist and hooks into the display and validation
 * of subscribe pages.
 */
class CapCaptchaPlugin extends phplistPlugin
{
    /** @var string the name of the version file */
    const VERSION_FILE = 'version.txt';

    /** @var string the base URI to cap service */
    private $baseURI;

    /** @var string the site key */
    private $siteKey;

    /** @var string the secret key */
    private $secretKey;

    /** @var string the error message */
    private $error_message;

    /** @var string the css class of code block */
    private $css_class;

    /** @var bool whether the site and secret keys have been entered */
    private $keysEntered;

    /*
     *  Inherited from phplistPlugin
     */
    public $name = 'CapCaptcha Plugin';
    public $description = 'Adds an CapCaptcha field to subscribe forms';
    public $documentationUrl = 'https://github.com/chriscorns/phplist-plugin-capcaptcha';
    public $authors = 'Chris Max Corns';
    public $coderoot;

    /**
     * Class constructor.
     * Initialises some dynamic variables.
     */
    public function __construct()
    {
        $this->coderoot = __DIR__ . '/' . __CLASS__ . '/';

        parent::__construct();

        $this->version = (is_file($f = $this->coderoot . self::VERSION_FILE))
            ? file_get_contents($f)
            : '';
    }

    /**
     * Provide the dependencies for enabling this plugin.
     *
     * @return array
     */
    public function dependencyCheck()
    {
        global $plugins;

        return array(
            'Common Plugin v3.28.0 or later installed' => (
                phpListPlugin::isEnabled('CommonPlugin')
                && version_compare($plugins['CommonPlugin']->version, '3.28.0') >= 0
            ),
            'phpList version 3.6.11 or later' => version_compare(VERSION, '3.6.11') >= 0,
        );
    }

    /**
     * Cache the plugin's config settings.
     * CapCaptcha will be used only when both the site key and secrety key have
     * been entered.
     */
    public function activate()
    {
        $this->settings = array(
            'capcaptcha_baseuri' => array(
                'description' => s('URI of your CapCaptcha service'),
                'type' => 'text',
                'value' => '',
                'allowempty' => false,
                'category' => 'CapCaptcha',
            ),
            'capcaptcha_sitekey' => array(
                'description' => s('CapCaptcha site key'),
                'type' => 'text',
                'value' => '',
                'allowempty' => false,
                'category' => 'CapCaptcha',
            ),
            'capcaptcha_secretkey' => array(
                'description' => s('CapCaptcha secret key'),
                'type' => 'text',
                'value' => '',
                'allowempty' => false,
                'category' => 'CapCaptcha',
            ),
            'capcaptcha_cssclass' => array(
                'description' => s('CSS class of captcha code block'),
                'type' => 'text',
                'value' => '',
                'allowempty' => true,
                'category' => 'CapCaptcha',
            ),
            'capcaptcha_errmsg' => array(
                'description' => s('Message to be displayed if CAPTCHA is not checked'),
                'type' => 'text',
                'value' => s('Please complete the captcha'),
                'allowempty' => false,
                'category' => 'CapCaptcha',
            )
        );

        parent::activate();

        $this->baseURI = getConfig('capcaptcha_baseuri');
        $this->siteKey = getConfig('capcaptcha_sitekey');
        $this->secretKey = getConfig('capcaptcha_secretkey');
        $this->error_message = getConfig('capcaptcha_errmsg');
        $this->css_class = getConfig('capcaptcha_cssclass');
        $this->keysEntered = $this->baseURI !== '' && $this->siteKey !== '' && $this->secretKey !== '';
    }

    /**
     * Provide the CapCaptcha html to be included in a subscription page.
     *
     * @param array $pageData subscribe page fields
     * @param int   $userId   user id
     *
     * @return string
     */
    public function displaySubscriptionChoice($pageData, $userID = 0)
    {
		global $language_module;
		
        if (empty($pageData['capcaptcha_include'])) {
            return '';
        }

        if (!$this->keysEntered) {
            return '';
        }

        $apiUrl = $this->baseURI;
		if ((strlen($apiUrl) > 9) && (substr($apiUrl, -1) != '/')) $apiUrl = "{$apiUrl}/";
		
		$strWidgetId = 'capw_'.strval(time());
		$strFloatingMode = ($pageData['capcaptcha_floating'] == 'no') ? 'false' : 'true';
		$strErrorMessage = addslashes($this->error_message);
		
        $code = <<<END
<div class="{$this->css_class}">
	<cap-widget id="{$strWidgetId}" data-cap-api-endpoint="{$apiUrl}{$this->siteKey}/"></cap-widget>
	<script type="text/javascript">
		document.addEventListener('DOMContentLoaded', function() {
			var cap_solved = false;
			var cap_floatingmode = {$strFloatingMode};
			window.CAP_CUSTOM_WASM_URL = "{$apiUrl}assets/cap_wasm_bg.wasm";
			const widget = document.querySelector('cap-widget');
			const frmsbm = document.querySelector('form[name="subscribeform"] input[type="submit"]');
			
			widget.addEventListener('solve', (e) => {
			  const token = e.detail.token;
			  if ((typeof(token) == 'string') && (token.length > 10)) cap_solved = true;
			});
			
			try {
				if (cap_floatingmode) {
					frmsbm.setAttribute('data-cap-floating', '#{$strWidgetId}');
					frmsbm.setAttribute('data-cap-floating-position', '{$pageData['capcaptcha_floating']}');
				}
				frmsbm.addEventListener('submit', function (e) {
					if (cap_solved) {
						return true;
					} else {
						alert("{$strErrorMessage}");
					}
					return false;
				}, false);
			} catch(e){}
			try {
				const js_widget = import('{$apiUrl}assets/widget.js');
				if (cap_floatingmode) {
					const js_floating = import('{$apiUrl}assets/floating.js');
				}
			} catch(e){}
		});
	</script>
</div>
END;
        return $code;
    }

    /**
     * Provide additional validation when a subscribe page has been submitted.
     *
     * @param array $pageData subscribe page fields
     *
     * @return string an error message to be displayed or an empty string
     *                when validation is successful
     */
    public function validateSubscriptionPage($pageData)
    {
        if (empty($pageData['capcaptcha_include'])) {
            return '';
        }

        if ($_GET['p'] == 'asubscribe' && !empty($pageData['capcaptcha_not_asubscribe'])) {
            return '';
        }

        if (!$this->keysEntered) {
            return '';
        }

        if (empty($_POST['cap-token'])) {
            return $this->error_message;
        }
		
		$apiUrl = $this->baseURI;
		if ((strlen($apiUrl) > 9) && (substr($apiUrl, -1) != '/')) $apiUrl = "{$apiUrl}/";
		
        
		$data = json_decode(file_get_contents("{$apiUrl}{$this->siteKey}/siteverify",
		  false, stream_context_create([
			'http' => [
			  'method' => 'POST',
			  'header' => "Content-Type: application/json\r\nUser-Agent: CapTokenVerifier (for IP {$_SERVER['REMOTE_ADDR']})\r\n",
			  'content' => json_encode(['secret'=>$this->secretKey,'response'=>$_POST['cap-token']])
			]
		  ])
		), true);
		
		

        if (($data['success'] ?? false)) {
            return '';
        } else {
			return 'unspecified error';
		}
		
    }

    /**
     * Provide html for the CapCaptcha options when editing a subscribe page.
     *
     * @param array $pageData subscribe page fields
     *
     * @return string additional html
     */
    public function displaySubscribepageEdit($pageData)
    {
		$include = $pageData['capcaptcha_include'] ?? false;
        $notAsubscribe = $pageData['capcaptcha_not_asubscribe'] ?? true;
		$floating = $pageData['capcaptcha_floating'] ?? 'no';
        $html =
              CHtml::label(s('Include CapCaptcha in the subscribe page'), 'capcaptcha_include')
			. CHtml::checkBox('capcaptcha_include', $include, array('value' => 1, 'uncheckValue' => 0))
			. CHtml::label(s('Do not validate CapCaptcha for asubscribe'), 'capcaptcha_not_asubscribe')
			. CHtml::checkBox('capcaptcha_not_asubscribe', $notAsubscribe, array('value' => 1, 'uncheckValue' => 0))
			. CHtml::label(s('Using the floating mode of the CapCaptcha widget'), 'capcaptcha_floating')
			. CHtml::dropDownList('capcaptcha_floating', $floating, array('no' => 'no', 'top' => 'top', 'bottom' => 'bottom'));

        return $html;
    }

    /**
     * Save the CapCaptcha settings.
     *
     * @param int $id subscribe page id
     */
    public function processSubscribePageEdit($id)
    {
        global $tables;
		
		$floating_vals = array('no','top','bottom');
		if (!in_array($_POST['capcaptcha_floating'], $floating_vals)) $_POST['capcaptcha_floating'] = 'no';

        Sql_Query(
            sprintf('
                REPLACE INTO %s
                (id, name, data)
                VALUES
                (%d, "capcaptcha_include", "%s"),
                (%d, "capcaptcha_not_asubscribe", "%s"),
                (%d, "capcaptcha_floating", "%s")
                ',
                $tables['subscribepage_data'],
                $id,
                $_POST['capcaptcha_include'],
                $id,
                $_POST['capcaptcha_not_asubscribe'],
                $id,
                $_POST['capcaptcha_floating']
            )
        );
    }
}
