<?php

// Run with php bin/test-model-settings.php. The WordPress stubs keep this offline.
if (PHP_SAPI !== 'cli') {
    exit;
}

define('ABSPATH', __DIR__);

function __($text, $domain) { return $text; }
function add_action(...$args) {}
function register_activation_hook(...$args) {}
function register_deactivation_hook(...$args) {}
function register_uninstall_hook(...$args) {}
function plugin_dir_path($file) { return dirname($file) . '/'; }
function plugin_dir_url($file) { return 'https://example.test/'; }
function wp_json_encode($value) { return json_encode($value); }
function sanitize_key($key) { return preg_replace('/[^a-z0-9_-]/', '', strtolower($key)); }
function wp_unslash($value) { return stripslashes($value); }
function is_wp_error($value) { return $value instanceof WP_Error; }
function esc_attr($value) { return htmlspecialchars($value, ENT_QUOTES); }
function esc_html($value) { return htmlspecialchars($value, ENT_QUOTES); }
function selected($option, $value, $display) { return $option === $value ? 'selected="selected"' : ''; }

function get_option($key, $default = false) {
    global $options;
    return $options[$key] ?? $default;
}

class WP_Error {
    public function __construct(public $code, public $message, public $data) {}
}

class DB_Logger {
    public static function log($message, $level, $context) {}
    public static function log_search_query($query) {}
}

class Test_Ai_Registry {
    public static $models_requested = [];
    public static $unavailable_model = null;

    public static function defaultRegistry() {
        return new self();
    }

    public function getProviderModel($provider, $model) {
        self::$models_requested[] = [$provider, $model];
        if ($model === self::$unavailable_model) {
            throw new InvalidArgumentException('Model missing from the configured provider.');
        }
        return (object) ['provider' => $provider, 'id' => $model];
    }
}

class_alias(Test_Ai_Registry::class, 'WordPress\AiClient\AiClient');

function wp_ai_client_prompt($prompt) {
    return new class {
        private $model;

        public function using_system_instruction($instruction) {
            return $this;
        }

        public function using_model($model) {
            $this->model = $model;
            return $this;
        }

        public function generate_text() {
            return $this->model->id;
        }
    };
}

function expect_same($expected, $actual, $description) {
    if ($expected !== $actual) {
        throw new RuntimeException($description . ': expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true));
    }
}

require dirname(__DIR__) . '/includes/class-wp-ai-search-settings.php';
require dirname(__DIR__) . '/wp-ai-search.php';

$settings = WP_AI_Search_Settings::get_instance();
$options = array();

expect_same('gemini-4-hydrogen', $settings->get_llm_model(), 'Default Google extraction model');
expect_same('gemini-4-hydrogen', $settings->get_llm_model('generative'), 'Default Google summary model');
expect_same(
    array('gemini-4-hydrogen', 'gemini-3.5-flash-lite'),
    array_keys($settings->get_models_for_provider('google')),
    'Google choices'
);

$options = array(
    'wp_ai_search_plugin_gemini_extraction_model' => 'gemini-3.1-flash-lite-preview',
    'wp_ai_search_plugin_generative_model' => 'gemini-3.7-flash'
);
expect_same('gemini-3.5-flash-lite', $settings->get_llm_model(), 'Legacy Google Flash-Lite setting');
expect_same('gemini-4-hydrogen', $settings->get_llm_model('generative'), 'Saved Google Flash setting');

$options['wp_ai_search_plugin_ai_provider'] = 'openai';
expect_same('gpt-6-luna', $settings->get_llm_model(), 'OpenAI does not inherit legacy Google settings');
expect_same('gpt-6-luna', $settings->get_llm_model('generative'), 'Wrong-provider model uses the OpenAI default');
expect_same('gpt-5.4-mini', $settings->sanitize_ai_model('gpt-5.4-mini'), 'Existing GPT Mini remains selectable');

$options['wp_ai_search_plugin_extraction_model'] = 'gpt-5.6-luna';
$options['wp_ai_search_plugin_generative_model'] = 'gpt-5.6-terra';
expect_same('gpt-6-luna', $settings->get_llm_model(), 'Saved Luna upgrades to GPT-6 Luna');
expect_same('gpt-6.1-terra', $settings->get_llm_model('generative'), 'Saved Terra upgrades to GPT-6.1 Terra');
expect_same('gpt-5.6-terra', $options['wp_ai_search_plugin_generative_model'], 'Upgrade does not rewrite the stored option');

ob_start();
$settings->render_field(array(
    'key' => 'generative_model',
    'field' => array('type' => 'select', 'options' => $settings->get_models_for_provider())
));
$model_select = ob_get_clean();
expect_same(true, str_contains($model_select, 'value="gpt-6.1-terra" selected="selected"'), 'Settings display the upgraded selection');

$_POST['wp_ai_search_plugin_ai_provider'] = 'google';
expect_same('gemini-3.5-flash-lite', $settings->sanitize_ai_model('gemini-3.5-flash-lite'), 'Submitted provider is used on save');
expect_same('gpt-6-luna', $settings->get_llm_model(), 'Runtime resolution uses the saved provider');
unset($_POST['wp_ai_search_plugin_ai_provider']);

$plugin = WP_AI_Search::get_instance();
(new ReflectionProperty($plugin, 'settings'))->setValue($plugin, $settings);
$extract = new ReflectionMethod($plugin, 'get_prompt_result');
$summarize = new ReflectionMethod($plugin, 'process_search_results');
expect_same('gpt-6-luna', $extract->invoke($plugin, 'Extract keywords.', 'test query'), 'Extraction sends the extraction model');
expect_same('gpt-6.1-terra', $summarize->invoke($plugin, 'Summarize.', array(), 'test query'), 'Summary sends the generative model');
expect_same(
    [['openai', 'gpt-6-luna'], ['openai', 'gpt-6.1-terra']],
    Test_Ai_Registry::$models_requested,
    'Both tasks resolve their exact model from the configured provider only'
);

Test_Ai_Registry::$unavailable_model = 'gpt-6.1-terra';
$error = $summarize->invoke($plugin, 'Summarize.', array(), 'test query');
expect_same(true, is_wp_error($error), 'An unavailable summary model returns a WordPress error');
expect_same(['status' => 503], $error->data, 'An unavailable summary model is reported as unavailable');
expect_same(
    [['openai', 'gpt-6-luna'], ['openai', 'gpt-6.1-terra'], ['openai', 'gpt-6.1-terra']],
    Test_Ai_Registry::$models_requested,
    'An unavailable model does not try another model or provider'
);

Test_Ai_Registry::$unavailable_model = 'gpt-6-luna';
expect_same('test query', $extract->invoke($plugin, 'Extract keywords.', 'test query'), 'Extraction failure falls back to the original query locally');

echo "Model settings tests passed.\n";
