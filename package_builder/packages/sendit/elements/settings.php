<?php

return [
    'si_storage_time' => [
        'value' => '86400',
        'xtype' => 'textfield',
        'area' => 'session',
    ],
    'si_token_ttl' => [
        'value' => '900',
        'xtype' => 'textfield',
        'area' => 'session',
    ],
    'si_token_grace' => [
        'value' => '60',
        'xtype' => 'textfield',
        'area' => 'session',
    ],
    'si_use_custom_session_id' => [
        'value' => '',
        'xtype' => 'combo-boolean',
        'area' => 'session',
    ],
    'si_js_config_path' => [
        'value' => '../configs/modules.inc.js',
        'xtype' => 'textfield',
        'area' => 'frontend',
    ],
    'si_frontend_js' => [
        'value' => '[[+assetsUrl]]components/sendit/js/web/index.js',
        'xtype' => 'textfield',
        'area' => 'frontend',
    ],
    'si_frontend_css' => [
        'value' => '[[+assetsUrl]]components/sendit/css/web/index.css',
        'xtype' => 'textfield',
        'area' => 'frontend',
    ],
    'si_precision' => [
        'value' => '2',
        'xtype' => 'textfield',
        'area' => 'uploads',
    ],
    'si_unset_params' => [
        'value' => 'emailTo,extends',
        'xtype' => 'textfield',
        'area' => 'general',
    ],
    'si_uploaddir' => [
        'value' => '[[+assetsUrl]]components/sendit/uploaded_files/',
        'xtype' => 'textfield',
        'area' => 'uploads',
    ],
    'si_path_to_presets' => [
        'value' => 'components/sendit/presets/sendit.inc.php',
        'xtype' => 'textfield',
        'area' => 'general',
    ],
    'si_allow_dirs' => [
        'value' => 'uploaded_files',
        'xtype' => 'textfield',
        'area' => 'uploads',
    ],
    'si_blocked_ext_extra' => [
        'value' => '',
        'xtype' => 'textfield',
        'area' => 'uploads',
    ],
    'si_check_file_content' => [
        'value' => '1',
        'xtype' => 'combo-boolean',
        'area' => 'uploads',
    ],
    'si_max_session_upload_mb' => [
        'value' => '100',
        'xtype' => 'textfield',
        'area' => 'uploads',
    ],
    'si_default_admin' => [
        'value' => '1',
        'xtype' => 'textfield',
        'area' => 'email',
    ],
    'si_default_email' => [
        'value' => '',
        'xtype' => 'textfield',
        'area' => 'email',
    ],
    'si_default_emailtpl' => [
        'value' => 'siDefaultEmail',
        'xtype' => 'textfield',
        'area' => 'email',
    ],
    'si_send_goal' => [
        'value' => '',
        'xtype' => 'combo-boolean',
        'area' => 'analytics',
    ],
    'si_counter_id' => [
        'value' => '',
        'xtype' => 'textfield',
        'area' => 'analytics',
    ],
    'si_pause_between_sending' => [
        'value' => '30',
        'xtype' => 'textfield',
        'area' => 'security',
    ],
    'si_max_sending_per_session' => [
        'value' => '2',
        'xtype' => 'textfield',
        'area' => 'security',
    ],
    'si_trusted_proxies' => [
        'value' => '',
        'xtype' => 'textfield',
        'area' => 'security',
    ],
    'si_code_ip_hourly_limit' => [
        'value' => '20',
        'xtype' => 'textfield',
        'area' => 'security',
    ],
    'si_code_ip_attempts' => [
        'value' => '30',
        'xtype' => 'textfield',
        'area' => 'security',
    ],
    'si_pagination_max_limit' => [
        'value' => '100',
        'xtype' => 'textfield',
        'area' => 'security',
    ],
    'si_debug' => [
        'value' => '1',
        'xtype' => 'combo-boolean',
        'area' => 'logging',
    ],
    'si_log_level' => [
        'value' => 'error',
        'xtype' => 'textfield',
        'area' => 'logging',
    ],
    'si_auth_fields' => [
        'value' => 'email,phone,mobilephone,username',
        'xtype' => 'textfield',
        'area' => 'auth',
    ],
    'si_auth_field_match' => [
        'value' => 'typed',
        'xtype' => 'textfield',
        'area' => 'auth',
    ],
    'si_auth_multiple' => [
        'value' => 'deny',
        'xtype' => 'textfield',
        'area' => 'auth',
    ],
    'si_auth_secret_mode' => [
        'value' => 'auto',
        'xtype' => 'textfield',
        'area' => 'auth',
    ],
    'si_auth_hide_user' => [
        'value' => '1',
        'xtype' => 'combo-boolean',
        'area' => 'auth',
    ],
    'si_code_sender' => [
        'value' => '',
        'xtype' => 'textfield',
        'area' => 'auth',
    ],
    'si_code_sender_path' => [
        'value' => '',
        'xtype' => 'textfield',
        'area' => 'auth',
    ],
    'si_code_email_subject' => [
        'value' => '',
        'xtype' => 'textfield',
        'area' => 'auth',
    ],
    'si_code_email_tpl' => [
        'value' => 'siCodeEmail',
        'xtype' => 'textfield',
        'area' => 'auth',
    ],
    'si_cabinet_page_id' => [
        'value' => '0',
        'xtype' => 'numberfield',
        'area' => 'auth',
    ],
];
