<?php

$is_production = env('APP_ENV') == 'production';

return [
    /*
    |--------------------------------------------------------------------------
    | Identity Manager
    |--------------------------------------------------------------------------
    |
    | The identity manager to use for user authentication. Options are:
    | - apache-shib: Apache mod_shib
    | - php-saml: OneLogin SAML PHP Toolkit
    |
    */
    'identity_manager' => env('CU_AUTH_IDENTITY_MANAGER', 'apache-shib'),

    /*
    |--------------------------------------------------------------------------
    | Require Local User
    |--------------------------------------------------------------------------
    |
    | Require a local user account in the application for the authenticated
    | remote user. This setting controls the CUAuthenticated event to handle
    | user login.
    |
    */
    'require_local_user' => env('REQUIRE_LOCAL_USER', false),

    /*
    |--------------------------------------------------------------------------
    | Require CUAuth
    |--------------------------------------------------------------------------
    |
    | Put every route in the "web" middleware group behind the CUAuth
    | middleware. If AppTesters is defined, it is also applied.
    |
    */
    'require_cu_auth' => boolval(env('REQUIRE_CU_AUTH', false)),

    /*
    |--------------------------------------------------------------------------
    | ApacheShib Configuration
    |--------------------------------------------------------------------------
    |
    | ApacheShib retrieves user data from server variables populated by the
    | Apache shibboleth module (mod_shib).
    |
    | The default user variable is "REMOTE_USER", but this may differ depending
    | on how mod_shib is configured.
    |
    */
    'apache_shib_user_variable' => env('APACHE_SHIB_USER_VARIABLE', 'REMOTE_USER'),

    /*
    |--------------------------------------------------------------------------
    | PHP-SAML Configuration
    |--------------------------------------------------------------------------
    |
    | Note: Configuration for the OneLogin SAML PHP Toolkit can be found
    | in config/php-saml-toolkit.php.
    |
    | The SAML keys and certificates are stored at cert_path on the cert_disk
    | filesystem disk, which must be private. When cert_disk is not set, the
    | application's default filesystem disk is used.
    |
    */
    'cert_disk' => env('SAML_CERT_DISK'),
    'cert_path' => env('SAML_CERT_PATH', 'keys'),

    /*
    |--------------------------------------------------------------------------
    | PHP-SAML IdP Metadata URLs
    |--------------------------------------------------------------------------
    |
    | Metadata for the Cornell IdPs, used by `php artisan cu-auth:generate-keys`
    | to retrieve IdP settings and certificates. Defaults to the production or
    | test IdP based on APP_ENV.
    |
    */
    'idp_metadata_urls' => [
        'cornell' => env('SAML_METADATA_URL_CORNELL', $is_production
            ? 'https://shibidp.cit.cornell.edu/idp/shibboleth'
            : 'https://shibidp-test.cit.cornell.edu/idp/shibboleth'),
        'weill' => env('SAML_METADATA_URL_WEILL', $is_production
            ? 'https://login.weill.cornell.edu/idp/saml2/idp/metadata.php'
            : 'https://login-test.weill.cornell.edu/idp/saml2/idp/metadata.php'),
    ],

    /*
    |--------------------------------------------------------------------------
    | PHP-SAML IdP Selection Mode
    |--------------------------------------------------------------------------
    |
    | How users get the IdP to log in with. Options are:
    | - single: the one IdP in config/php-saml-toolkit.php
    | - discovery: choose at a SAML discovery service (CIT idselect)
    | - page: choose on this package's selection page (/sso/select)
    |
    */
    'idp_selection_mode' => env('SAML_IDP_SELECTION', 'single'),

    /*
    |--------------------------------------------------------------------------
    | PHP-SAML IdP Selection
    |--------------------------------------------------------------------------
    |
    | Settings for each idp_selection_mode. 'idps' are the IdPs users can
    | choose, keyed by 'idp_metadata_urls' above.
    |
    */
    'idp_selection' => [
        'discovery' => [
            'idps' => ['cornell', 'weill'],

            'url' => env('SAML_IDP_DISCOVERY_URL', $is_production
                ? 'https://idselect.idm.cit.cornell.edu/idselect/select.html'
                : 'https://idselect-test.idm.cit.cornell.edu/idselect/select.html'),
        ],

        'page' => [
            'idps' => [
                'cornell' => [
                    'label' => 'Cornell NetID',
                    'info_text' => 'More information about NetID',
                    'info_url' => 'https://netid.cornell.edu/',
                ],
                'weill' => [
                    'label' => 'Weill Cornell Medicine (CWID)',
                    'info_text' => 'More information about WCM CWID',
                    'info_url' => 'https://its.weill.cornell.edu/services/accounts-and-access/center-wide-id',
                ],
            ],

            'heading' => env('SAML_IDP_SELECTION_HEADING', 'Select Your Cornell Login'),

            'view' => env('SAML_IDP_SELECTION_VIEW', 'cu-auth::select'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | AppTesters Configuration
    |--------------------------------------------------------------------------
    |
    | Comma-separated list of users to allow in development environments.
    | APP_TESTERS_FIELD is the field on the user model to compare against.
    |
    | For local development without SSO (apache-shib or php-saml), you can add
    | CU_AUTH_REMOTE_USER=<netid> to your project .env file to log in as that
    | user. It is ignored in production. REMOTE_USER=<netid> also works, unless
    | the web server sets REMOTE_USER itself (nginx and Caddy pass it empty).
    |
    */
    'app_testers' => env('APP_TESTERS', ''),
    'app_testers_field' => env('APP_TESTERS_FIELD', 'netid'),
    'remote_user_override' => env('CU_AUTH_REMOTE_USER') ?: env('REMOTE_USER'),

    /*
    |--------------------------------------------------------------------------
    | Allow Local Login
    |--------------------------------------------------------------------------
    |
    | Allow Laravel password-based login? Typically, this would only be used
    | for local or automated testing.
    |
    */
    'allow_local_login' => boolval(env('ALLOW_LOCAL_LOGIN', false)),

    /*
    |--------------------------------------------------------------------------
    | Restrict Access for Livewire Updates
    |--------------------------------------------------------------------------
    |
    | Add global middleware protection against unauthenticated posting to
    | /livewire/update.
    |
    */
    'require_livewire_auth' => boolval(env('REQUIRE_LIVEWIRE_AUTH', false)),
];
