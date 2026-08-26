# CapCaptcha Plugin #

## Description ##

This plugin provides an Cap-Captcha field on subscribe forms. See https://trycap.dev/ for information on how Cap works.

The plugin is based on codes from Duncan Camerons [hCaptcha-Plugin](https://github.com/bramley/phplist-plugin-hcaptcha/).

## Installation ##

### Dependencies ###

The plugin requires phplist version 3.6.11 or later and php version 7 or later.

The plugin also requires the CommonPlugin version 3.28.0 or later.

You must also create a site key on your Cap instance, then enter the site key and the secret key into the plugin's settings.

### Install through phplist ###

Install on the Manage Plugins page (menu Config > Plugins) using the package URL
`https://github.com/chriscorns/phplist-plugin-capcaptcha/archive/master.zip`

## Version history ##

    version         Description
	1.0.2+20260826	Add user agent string with IP address info for siteverification
	1.0.1+20260825	Some bugfixes and small changes
    1.0.0+20260824  First release
