<?php
/**
 * CapCaptchaPlugin for phplist.
 *
 * This file is a part of CapCaptchaPlugin.
 *
 * @author    Duncan Cameron
 * @copyright 2021 Duncan Cameron
 * @license   http://www.gnu.org/licenses/gpl.html GNU General Public License, Version 3
 *
 * @see       https://trycap.dev/
 */
use phpList\plugin\Common\FrontendTranslator;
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

    /** @var bool whether the site and secret keys have been entered */
    private $keysEntered;

    /*
     *  Inherited from phplistPlugin
     */
    public $name = 'CapCaptcha Plugin';
    public $description = 'Adds an CapCaptcha field to subscribe forms';
    public $documentationUrl = 'https://services.filmtheaterbetriebe.de/sources/phplist_plugins/cap_captcha/README.md';
    public $authors = 'Markus Breitschuh';
    public $coderoot;

    /**
     * Derive the Google language code from the subscribe page language file name.
     *
     * @see https://developers.google.com/recaptcha/docs/language
     *
     * @param string $languageFile the language file name
     *
     * @return string the language code, or an empty string when it cannot
     *                be derived
     */
    private function languageCode($languageFile)
    {
        $fileToCode = array(
            'afrikaans.inc' => 'af',
            'arabic.inc' => 'ar',
            'belgianflemish.inc' => '',
            'bosnian.inc' => 'bs',
            'bulgarian.inc' => 'bg',
            'catalan.inc' => 'ca',
            'croatian.inc' => 'hr',
            'czech.inc' => 'cs',
            'danish.inc' => 'da',
            'dutch.inc' => 'nl',
            'english-gaelic.inc' => 'en-GB',
            'english.inc' => 'en-GB',
            'english-usa.inc' => 'en',
            'estonian.inc' => 'et',
            'finnish.inc' => 'fi',
            'french.inc' => 'fr',
            'german.inc' => 'de',
            'greek.inc' => 'el',
            'hebrew.inc' => 'iw',
            'hungarian.inc' => 'hu',
            'indonesian.inc' => 'id',
            'italian.inc' => 'it',
            'japanese.inc' => 'ja',
            'latinamerican.inc' => 'es',
            'norwegian.inc' => 'no',
            'persian.inc' => 'fa',
            'polish.inc' => 'pl',
            'portuguese.inc' => 'pt',
            'portuguese_pt.inc' => 'pt-PT',
            'romanian.inc' => 'ro',
            'russian.inc' => 'ru',
            'serbian.inc' => 'sr',
            'slovenian.inc' => 'sl',
            'spanish.inc' => 'es',
            'swedish.inc' => 'sv',
            'swissgerman.inc' => 'de-CH',
            'tchinese.inc' => 'zh-TW',
            'turkish.inc' => 'tr',
            'ukrainian.inc' => 'uk',
            'usa.inc' => 'en',
            'vietnamese.inc' => 'vi',
        );

        return isset($fileToCode[$languageFile]) ? $fileToCode[$languageFile] : '';
    }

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
        );

        parent::activate();

        $this->baseURI = getConfig('capcaptcha_baseuri');
        $this->siteKey = getConfig('capcaptcha_sitekey');
        $this->secretKey = getConfig('capcaptcha_secretkey');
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
        if (empty($pageData['capcaptcha_include'])) {
            return '';
        }

        if (!$this->keysEntered) {
            return '';
        }
		
        $apiUrl = $this->baseURI;
		if ((strlen($apiUrl) > 9) && (substr($apiUrl, -1) != '/')) $apiUrl = "{$apiUrl}/";
		
		$strWidgetId = 'capw_def';
		$jsWidget = "<script src=\"{$apiUrl}assets/widget.js\"></script>";
		$jsFloating = '';
		$strFloatingMode = 'false';
		$strFloatingPosition = '';
		if ($pageData['capcaptcha_floating'] != 'no') {
			$strWidgetId = 'capw_flt';
			$jsFloating = "<script src=\"{$apiUrl}assets/floating.js\"></script>";
			$strFloatingMode = 'true';
			$strFloatingPosition = $pageData['capcaptcha_floating'];
		}
		$strWidgetId = $strWidgetId.strval(time());
		
        $format = <<<'END'
%s
%s
<cap-widget id="%s" data-cap-api-endpoint="%s%s/"></cap-widget>
<script type="text/javascript">
$( document ).ready(function() {
	var cap_solved = false;
	var cap_floatingmode = %s;
	if (cap_floatingmode) {
		$("form[name=subscribeform] input[type=submit]").attr('data-cap-floating', '#%s').attr('data-cap-floating-position', '%s');
	}
	const widget = document.querySelector("cap-widget");
	widget.addEventListener("solve", (e) => {
	  const token = e.detail.token;
	  if ((typeof(token) == 'string') && (token.length > 10)) return true;
	});
    $("form[name=subscribeform]").submit(function(ev) {
        if (cap_solved) {
            return true;
        } else {
			alert("%s");
		}
        return false;
    });
});
</script>
END;
        $translator = new FrontendTranslator($pageData, $this->coderoot);

        return sprintf(
            $format,
            $jsWidget,
			$jsFloating,
			$strWidgetId,
			$apiUrl,
            $this->siteKey,
			$strFloatingMode,
			$strWidgetId,
			$strFloatingPosition,
            addslashes($translator->s('Please complete the captcha'))
        );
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
            $translator = new FrontendTranslator($pageData, $this->coderoot);

            return $translator->s('Please complete the captcha');
        }
		
		$apiUrl = $this->baseURI;
		if ((strlen($apiUrl) > 9) && (substr($apiUrl, -1) != '/')) $apiUrl = "{$apiUrl}/";
		
        
		$data = json_decode(file_get_contents("{$apiUrl}{$this->siteKey}/siteverify",
		  false, stream_context_create([
			'http' => [
			  'method' => 'POST',
			  'header' => 'Content-Type: application/json',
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
        $include = isset($pageData['capcaptcha_include']) ? (bool) $pageData['capcaptcha_include'] : false;
        $notAsubscribe = isset($pageData['capcaptcha_not_asubscribe']) ? (bool) $pageData['capcaptcha_not_asubscribe'] : true;
        $floating = isset($pageData['capcaptcha_floating']) ? $pageData['capcaptcha_floating'] : 'no';
        $html =
              CHtml::label(s('Include CapCaptcha in the subscribe page'), 'capcaptcha_include')
			. CHtml::checkBox('capcaptcha_include', $include, array('value' => 1, 'uncheckValue' => 0))
			. '<p></p>'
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
                (%d, "capcaptcha_floating", "%s"),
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
