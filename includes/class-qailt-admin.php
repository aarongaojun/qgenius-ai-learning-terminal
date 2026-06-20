<?php
if (!defined('ABSPATH')) exit;

class QAILT_Admin {
    public static function init() {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
        add_action('admin_post_qailt_save_terminal', [__CLASS__, 'save_terminal']);
        add_action('admin_post_qailt_delete_terminal', [__CLASS__, 'delete_terminal']);
        add_action('admin_post_qailt_save_settings', [__CLASS__, 'save_settings']);
        add_action('admin_post_qailt_test_provider', [__CLASS__, 'test_provider']);
        add_action('admin_post_qailt_export_profiles', [__CLASS__, 'export_profiles']);
        add_action('admin_post_qailt_export_profile', [__CLASS__, 'export_profile']);
        add_action('admin_post_qailt_import_profiles', [__CLASS__, 'import_profiles']);
        add_action('admin_post_qailt_prune_logs', [__CLASS__, 'prune_logs']);
    }

    public static function menu() {
        add_menu_page('AI Learning Terminal', 'AI Learning Terminal', 'manage_options', 'qailt-terminals', [__CLASS__, 'terminals_page'], 'dashicons-editor-code', 58);
        add_submenu_page('qailt-terminals', 'All Terminals', 'All Terminals', 'manage_options', 'qailt-terminals', [__CLASS__, 'terminals_page']);
        add_submenu_page('qailt-terminals', 'Add New Terminal', 'Add New Terminal', 'manage_options', 'qailt-terminal-edit', [__CLASS__, 'edit_page']);
        add_submenu_page('qailt-terminals', 'Settings', 'Settings', 'manage_options', 'qailt-settings', [__CLASS__, 'settings_page']);
        add_submenu_page('qailt-terminals', 'Logs', 'Logs', 'manage_options', 'qailt-logs', [__CLASS__, 'logs_page']);
        add_submenu_page('qailt-terminals', 'Import / Export', 'Import / Export', 'manage_options', 'qailt-import-export', [__CLASS__, 'import_export_page']);
    }

    public static function assets($hook) {
        if (strpos($hook, 'qailt') === false) return;
        wp_enqueue_style('qailt-admin', QAILT_PLUGIN_URL . 'admin/css/admin.css', [], QAILT_VERSION);
    }

    public static function terminals_page() {
        self::require_cap();
        $repo = new QAILT_Repository();
        $rows = $repo->get_terminals();
        ?>
        <div class="wrap qailt-admin">
            <h1>AI Learning Terminal <a href="<?php echo esc_url(admin_url('admin.php?page=qailt-terminal-edit')); ?>" class="page-title-action">Add New</a></h1>
            <?php self::notice(); ?>
            <table class="widefat striped">
                <thead><tr><th>Name</th><th>Terminal ID</th><th>Type</th><th>Model</th><th>Status</th><th>Shortcode</th><th>Updated</th><th>Actions</th></tr></thead>
                <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="8">No terminal profiles yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><strong><?php echo esc_html($row['name']); ?></strong></td>
                        <td><?php echo esc_html($row['terminal_id']); ?></td>
                        <td><?php echo esc_html($row['type']); ?></td>
                        <td><?php echo esc_html($row['model']); ?></td>
                        <td><?php echo esc_html($row['status']); ?></td>
                        <td><code>[ai_learning_terminal id="<?php echo esc_attr($row['terminal_id']); ?>"]</code></td>
                        <td><?php echo esc_html($row['updated_at']); ?></td>
                        <td>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=qailt-terminal-edit&id=' . (int) $row['id'])); ?>">Edit</a>
                            |
                            <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=qailt_export_profile&id=' . (int) $row['id']), 'qailt_export_profile')); ?>">Export</a>
                            |
                            <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=qailt_delete_terminal&id=' . (int) $row['id']), 'qailt_delete_terminal')); ?>" onclick="return confirm('Delete this terminal profile?')">Delete</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public static function edit_page() {
        self::require_cap();
        $repo = new QAILT_Repository();
        $terminal = !empty($_GET['id']) ? $repo->get_terminal_by_id((int) $_GET['id']) : null;
        $settings = $terminal['settings'] ?? [];
        $terminal = wp_parse_args($terminal ?: [], [
            'id' => 0,
            'terminal_id' => '',
            'name' => '',
            'description' => '',
            'type' => 'Python',
            'status' => 'draft',
            'provider' => '',
            'model' => '',
            'temperature' => 0.2,
            'max_tokens' => 1200,
            'timeout' => 30,
            'system_prompt' => self::default_system_prompt(),
        ]);
        $settings = wp_parse_args($settings, [
            'learner_level' => 'Beginner',
            'feedback_style' => 'Gentle Tutor',
            'direct_answer_policy' => '先给提示，再给答案',
            'feedback_language' => 'Chinese',
            'show_confidence' => 1,
            'show_disclaimer' => 1,
            'show_reference_answer' => 0,
            'save_practice_logs' => 1,
            'enabled_actions' => ['simulate_run', 'debug', 'explain'],
            'learning_goal' => '',
            'task_brief' => '',
            'evaluation_criteria' => '',
            'course_context' => '',
            'completion_policy' => '',
            'example_input' => '',
            'example_output' => '',
            'reference_answer' => '',
        ]);
        ?>
        <div class="wrap qailt-admin">
            <h1><?php echo $terminal['id'] ? 'Edit Terminal' : 'Add New Terminal'; ?></h1>
            <?php self::notice(); ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('qailt_save_terminal'); ?>
                <input type="hidden" name="action" value="qailt_save_terminal">
                <input type="hidden" name="id" value="<?php echo esc_attr($terminal['id']); ?>">
                <div class="qailt-form-grid">
                    <section class="qailt-panel">
                        <h2>Basic Information</h2>
                        <?php self::text('name', 'Terminal Name', $terminal['name']); ?>
                        <?php self::text('terminal_id', 'Terminal ID', $terminal['terminal_id'], 'python_basic'); ?>
                        <?php self::textarea('description', 'Description', $terminal['description'], 3); ?>
                        <?php self::select('type', 'Terminal Type', $terminal['type'], ['Python','JavaScript','SQL','Shell','Git','Prompt','Skills','Agent','Custom']); ?>
                        <?php self::select('status', 'Status', $terminal['status'], ['active','draft','disabled']); ?>
                    </section>
                    <section class="qailt-panel">
                        <h2>Model Settings</h2>
                        <?php self::select('provider', 'Provider', $terminal['provider'], [''=>'Use Global Default','openai'=>'OpenAI','anthropic'=>'Anthropic','deepseek'=>'DeepSeek','openrouter'=>'OpenRouter','ollama'=>'Ollama','custom'=>'Custom API']); ?>
                        <?php self::text('model', 'Model', $terminal['model'], 'gpt-4.1-mini'); ?>
                        <?php self::text('temperature', 'Temperature', $terminal['temperature']); ?>
                        <?php self::text('max_tokens', 'Max Tokens', $terminal['max_tokens']); ?>
                        <?php self::text('timeout', 'Timeout Seconds', $terminal['timeout']); ?>
                    </section>
                    <section class="qailt-panel">
                        <h2>Teaching Settings</h2>
                        <?php self::select('settings[learner_level]', 'Learner Level', $settings['learner_level'], ['Beginner','Intermediate','Advanced','Custom']); ?>
                        <?php self::select('settings[feedback_style]', 'Feedback Style', $settings['feedback_style'], ['Gentle Tutor','Strict Reviewer','Exam Coach','Product Thinking Coach','Custom']); ?>
                        <?php self::select('settings[direct_answer_policy]', 'Direct Answer Policy', $settings['direct_answer_policy'], ['直接给答案','先给提示，再给答案','不给完整答案，只给引导','根据错误次数逐步增加提示']); ?>
                        <?php self::select('settings[feedback_language]', 'Language of Feedback', $settings['feedback_language'], ['Chinese','English','Auto']); ?>
                        <?php self::checkbox('settings[show_confidence]', 'Show Confidence', $settings['show_confidence']); ?>
                        <?php self::checkbox('settings[show_disclaimer]', 'Show Disclaimer', $settings['show_disclaimer']); ?>
                        <?php self::checkbox('settings[show_reference_answer]', 'Show Reference Answer', $settings['show_reference_answer']); ?>
                        <?php self::checkbox('settings[save_practice_logs]', 'Save Practice Logs', $settings['save_practice_logs']); ?>
                        <div class="qailt-field">
                            <span>Enabled Actions</span>
                            <?php
                            $enabled = (array) ($settings['enabled_actions'] ?? []);
                            self::action_checkbox('simulate_run', '模拟运行', $enabled);
                            self::action_checkbox('debug', '帮我纠错', $enabled);
                            self::action_checkbox('explain', '解释代码', $enabled);
                            self::action_checkbox('hint', '给我提示', $enabled);
                            self::action_checkbox('next_challenge', '生成下一题', $enabled);
                            self::action_checkbox('check_completion', '检查是否完成任务', $enabled);
                            ?>
                        </div>
                    </section>
                    <section class="qailt-panel">
                        <h2>Learning Context</h2>
                        <?php self::textarea('settings[learning_goal]', 'Learning Goal', $settings['learning_goal'], 4); ?>
                        <?php self::textarea('settings[task_brief]', 'Task Brief', $settings['task_brief'], 5); ?>
                        <?php self::textarea('settings[evaluation_criteria]', 'Evaluation Criteria', $settings['evaluation_criteria'], 5); ?>
                        <?php self::textarea('settings[course_context]', 'Course Context', $settings['course_context'], 5); ?>
                        <?php self::textarea('settings[completion_policy]', 'Completion Policy', $settings['completion_policy'], 4); ?>
                    </section>
                    <section class="qailt-panel">
                        <h2>Examples</h2>
                        <?php self::textarea('settings[example_input]', 'Example Input', $settings['example_input'], 5); ?>
                        <?php self::textarea('settings[example_output]', 'Example Output', $settings['example_output'], 5); ?>
                        <?php self::textarea('settings[reference_answer]', 'Reference Answer', $settings['reference_answer'], 5); ?>
                    </section>
                </div>
                <section class="qailt-panel">
                    <h2>System Prompt</h2>
                    <?php self::textarea('system_prompt', '', $terminal['system_prompt'], 10); ?>
                </section>
                <?php submit_button('Save Terminal'); ?>
            </form>
        </div>
        <?php
    }

    public static function settings_page() {
        self::require_cap();
        $s = QAILT_Plugin::settings();
        ?>
        <div class="wrap qailt-admin">
            <h1>AI Learning Terminal Settings</h1>
            <?php self::notice(); ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('qailt_save_settings'); ?>
                <input type="hidden" name="action" value="qailt_save_settings">
                <div class="qailt-form-grid">
                    <section class="qailt-panel">
                        <h2>API Keys</h2>
                        <p class="description">API keys are stored in WordPress options unless overridden by constants in <code>wp-config.php</code>. Supported constants: <code>QAILT_OPENAI_API_KEY</code>, <code>QAILT_ANTHROPIC_API_KEY</code>, <code>QAILT_DEEPSEEK_API_KEY</code>, <code>QAILT_OPENROUTER_API_KEY</code>, <code>QAILT_CUSTOM_API_KEY</code>, <code>QAILT_CUSTOM_API_ENDPOINT</code>, <code>QAILT_OLLAMA_ENDPOINT</code>.</p>
                        <?php self::password('openai_api_key', 'OpenAI API Key', $s['openai_api_key']); ?>
                        <?php self::password('anthropic_api_key', 'Anthropic API Key', $s['anthropic_api_key']); ?>
                        <?php self::password('deepseek_api_key', 'DeepSeek API Key', $s['deepseek_api_key']); ?>
                        <?php self::password('openrouter_api_key', 'OpenRouter API Key', $s['openrouter_api_key']); ?>
                        <?php self::password('custom_api_key', 'Custom API Key', $s['custom_api_key']); ?>
                        <?php self::text('custom_api_endpoint', 'Custom API Endpoint', $s['custom_api_endpoint']); ?>
                        <?php self::text('ollama_endpoint', 'Ollama Local Endpoint', $s['ollama_endpoint']); ?>
                        <div class="qailt-constant-status">
                            <strong>Constant overrides:</strong> <?php echo esc_html(self::constant_status()); ?>
                        </div>
                        <div class="qailt-test-links">
                            <strong>Test connection:</strong>
                            <?php foreach (['openai'=>'OpenAI','deepseek'=>'DeepSeek','openrouter'=>'OpenRouter','ollama'=>'Ollama','custom'=>'Custom','anthropic'=>'Anthropic'] as $provider => $label): ?>
                                <a class="button button-small" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=qailt_test_provider&provider=' . $provider), 'qailt_test_provider')); ?>"><?php echo esc_html($label); ?></a>
                            <?php endforeach; ?>
                        </div>
                    </section>
                    <section class="qailt-panel">
                        <h2>Defaults</h2>
                        <?php self::select('default_provider', 'Default Provider', $s['default_provider'], ['openai'=>'OpenAI','anthropic'=>'Anthropic','deepseek'=>'DeepSeek','openrouter'=>'OpenRouter','ollama'=>'Ollama','custom'=>'Custom API']); ?>
                        <?php self::text('default_model', 'Default Model', $s['default_model']); ?>
                        <?php self::text('default_temperature', 'Default Temperature', $s['default_temperature']); ?>
                        <?php self::text('default_max_tokens', 'Default Max Tokens', $s['default_max_tokens']); ?>
                        <?php self::text('timeout', 'Default Timeout', $s['timeout']); ?>
                    </section>
                    <section class="qailt-panel">
                        <h2>Rate Limits</h2>
                        <?php self::checkbox('allow_guests', 'Allow Guests', $s['allow_guests']); ?>
                        <?php self::text('login_url', 'Login URL', $s['login_url']); ?>
                        <?php self::text('register_url', 'Register URL', $s['register_url']); ?>
                        <?php self::text('guest_daily_limit', 'Guest Daily Limit', $s['guest_daily_limit']); ?>
                        <?php self::text('user_daily_limit', 'User Daily Limit', $s['user_daily_limit']); ?>
                        <?php self::text('ip_minute_limit', 'IP Per-minute Limit', $s['ip_minute_limit']); ?>
                        <?php self::text('max_input_chars', 'Max Input Characters', $s['max_input_chars']); ?>
                    </section>
                    <section class="qailt-panel">
                        <h2>Data & Privacy</h2>
                        <?php self::select('log_mode', 'Log Mode', $s['log_mode'], ['full'=>'Full logs','stats'=>'Stats only','none'=>'Do not log']); ?>
                        <?php self::checkbox('save_user_input', 'Save User Input', $s['save_user_input']); ?>
                        <?php self::checkbox('save_ai_response', 'Save AI Response', $s['save_ai_response']); ?>
                        <?php self::text('log_retention_days', 'Log Retention Days', $s['log_retention_days']); ?>
                        <?php self::checkbox('privacy_notice', 'Show Privacy Notice', $s['privacy_notice']); ?>
                    </section>
                </div>
                <?php submit_button('Save Settings'); ?>
            </form>
        </div>
        <?php
    }

    public static function logs_page() {
        self::require_cap();
        $repo = new QAILT_Repository();
        $filters = [
            'terminal_id' => sanitize_text_field($_GET['terminal_id'] ?? ''),
            'action' => sanitize_key($_GET['log_action'] ?? ''),
            'date_from' => sanitize_text_field($_GET['date_from'] ?? ''),
            'date_to' => sanitize_text_field($_GET['date_to'] ?? ''),
        ];
        $logs = $repo->get_logs(100, $filters);
        $summary = $repo->usage_summary($filters);
        $terminals = $repo->get_terminals();
        ?>
        <div class="wrap qailt-admin">
            <h1>Logs</h1>
            <?php self::notice(); ?>
            <form method="get" class="qailt-log-filter">
                <input type="hidden" name="page" value="qailt-logs">
                <label>Terminal
                    <select name="terminal_id">
                        <option value="">All</option>
                        <?php foreach ($terminals as $terminal): ?>
                            <option value="<?php echo esc_attr($terminal['terminal_id']); ?>" <?php selected($filters['terminal_id'], $terminal['terminal_id']); ?>><?php echo esc_html($terminal['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Action
                    <select name="log_action">
                        <option value="">All</option>
                        <?php foreach (['simulate_run','debug','explain','hint','next_challenge','check_completion'] as $action): ?>
                            <option value="<?php echo esc_attr($action); ?>" <?php selected($filters['action'], $action); ?>><?php echo esc_html($action); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>From <input type="date" name="date_from" value="<?php echo esc_attr($filters['date_from']); ?>"></label>
                <label>To <input type="date" name="date_to" value="<?php echo esc_attr($filters['date_to']); ?>"></label>
                <?php submit_button('Filter', 'secondary', 'submit', false); ?>
            </form>
            <div class="qailt-summary-cards">
                <div><strong><?php echo esc_html((int) ($summary['requests'] ?? 0)); ?></strong><span>Requests</span></div>
                <div><strong><?php echo esc_html((int) ($summary['tokens_input'] ?? 0)); ?></strong><span>Input tokens</span></div>
                <div><strong><?php echo esc_html((int) ($summary['tokens_output'] ?? 0)); ?></strong><span>Output tokens</span></div>
                <div><strong><?php echo esc_html((int) round((float) ($summary['avg_latency_ms'] ?? 0))); ?> ms</strong><span>Avg latency</span></div>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('qailt_prune_logs'); ?>
                <input type="hidden" name="action" value="qailt_prune_logs">
                <?php submit_button('Prune Old Logs', 'secondary', 'submit', false); ?>
            </form>
            <table class="widefat striped qailt-logs">
                <thead><tr><th>Created</th><th>User</th><th>Terminal</th><th>Action</th><th>Model</th><th>Latency</th><th>Input</th><th>Response</th></tr></thead>
                <tbody>
                <?php if (!$logs): ?><tr><td colspan="8">No logs yet.</td></tr><?php endif; ?>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?php echo esc_html($log['created_at']); ?></td>
                        <td><?php echo esc_html($log['user_id']); ?></td>
                        <td><?php echo esc_html($log['terminal_id']); ?></td>
                        <td><?php echo esc_html($log['action']); ?></td>
                        <td><?php echo esc_html($log['model']); ?></td>
                        <td><?php echo esc_html($log['latency_ms']); ?> ms</td>
                        <td><pre><?php echo esc_html(wp_trim_words($log['user_input'] ?? '', 30)); ?></pre></td>
                        <td><pre><?php echo esc_html(wp_trim_words($log['ai_response'] ?? '', 30)); ?></pre></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public static function import_export_page() {
        self::require_cap();
        ?>
        <div class="wrap qailt-admin">
            <h1>Import / Export Terminal Profiles</h1>
            <?php self::notice(); ?>
            <section class="qailt-panel">
                <h2>Export</h2>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('qailt_export_profiles'); ?>
                    <input type="hidden" name="action" value="qailt_export_profiles">
                    <?php submit_button('Download Profiles JSON', 'secondary'); ?>
                </form>
            </section>
            <section class="qailt-panel">
                <h2>Import</h2>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data">
                    <?php wp_nonce_field('qailt_import_profiles'); ?>
                    <input type="hidden" name="action" value="qailt_import_profiles">
                    <label class="qailt-field"><span>Profiles JSON</span><input type="file" name="profiles_json" accept="application/json"></label>
                    <?php self::select('conflict_strategy', 'If Terminal ID already exists', 'overwrite', ['overwrite'=>'Overwrite existing profile','skip'=>'Skip existing profile','copy'=>'Import as a copy']); ?>
                    <?php submit_button('Import Profiles'); ?>
                </form>
            </section>
        </div>
        <?php
    }

    public static function save_terminal() {
        self::require_cap();
        check_admin_referer('qailt_save_terminal');
        $repo = new QAILT_Repository();
        $data = wp_unslash($_POST);
        $result = $repo->save_terminal($data);
        $status = is_wp_error($result) ? 'error' : 'saved';
        wp_safe_redirect(admin_url('admin.php?page=qailt-terminals&qailt_status=' . $status));
        exit;
    }

    public static function delete_terminal() {
        self::require_cap();
        check_admin_referer('qailt_delete_terminal');
        $repo = new QAILT_Repository();
        $repo->delete_terminal((int) ($_GET['id'] ?? 0));
        wp_safe_redirect(admin_url('admin.php?page=qailt-terminals&qailt_status=deleted'));
        exit;
    }

    public static function save_settings() {
        self::require_cap();
        check_admin_referer('qailt_save_settings');
        $current = wp_parse_args(get_option('qailt_settings', []), QAILT_Plugin::default_settings());
        $posted = wp_unslash($_POST);
        $keys = array_keys(QAILT_Plugin::default_settings());
        $settings = [];
        foreach ($keys as $key) {
            if (strpos($key, 'api_key') !== false && isset($posted[$key]) && $posted[$key] === '') {
                $settings[$key] = $current[$key] ?? '';
            } elseif (isset($posted[$key])) {
                if (in_array($key, ['login_url', 'register_url', 'custom_api_endpoint', 'ollama_endpoint'], true)) {
                    $settings[$key] = esc_url_raw($posted[$key]);
                    continue;
                }
                $settings[$key] = sanitize_text_field($posted[$key]);
            } else {
                $settings[$key] = in_array($key, ['allow_guests','save_user_input','save_ai_response','privacy_notice'], true) ? 0 : ($current[$key] ?? '');
            }
        }
        QAILT_Plugin::update_settings($settings);
        wp_safe_redirect(admin_url('admin.php?page=qailt-settings&qailt_status=saved'));
        exit;
    }

    public static function test_provider() {
        self::require_cap();
        check_admin_referer('qailt_test_provider');
        $provider = sanitize_key($_REQUEST['provider'] ?? '');
        $client = new QAILT_AI_Client();
        $result = $client->test_provider($provider);
        $status = is_wp_error($result) ? 'test_failed' : 'test_ok';
        $message = is_wp_error($result) ? $result->get_error_message() : ($result['message'] ?? 'Connection test passed.');
        wp_safe_redirect(admin_url('admin.php?page=qailt-settings&qailt_status=' . $status . '&qailt_message=' . rawurlencode($message)));
        exit;
    }

    public static function export_profiles() {
        self::require_cap();
        check_admin_referer('qailt_export_profiles');
        $repo = new QAILT_Repository();
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="ai-learning-terminal-profiles.json"');
        echo wp_json_encode($repo->export_profiles(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    public static function export_profile() {
        self::require_cap();
        check_admin_referer('qailt_export_profile');
        $repo = new QAILT_Repository();
        $profile = $repo->export_profile((int) ($_GET['id'] ?? 0));
        if (!$profile) wp_die('Profile not found.');
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . sanitize_file_name($profile['terminal_id']) . '.json"');
        echo wp_json_encode($profile, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    public static function import_profiles() {
        self::require_cap();
        check_admin_referer('qailt_import_profiles');
        $count = 0;
        if (!empty($_FILES['profiles_json']['tmp_name'])) {
            $json = file_get_contents($_FILES['profiles_json']['tmp_name']);
            $data = json_decode($json, true);
            if (isset($data['terminal_id'])) $data = [$data];
            $repo = new QAILT_Repository();
            $strategy = sanitize_key($_POST['conflict_strategy'] ?? 'overwrite');
            $result = $repo->import_profiles($data, in_array($strategy, ['overwrite', 'skip', 'copy'], true) ? $strategy : 'overwrite');
            $count = (int) ($result['imported'] ?? 0);
        }
        wp_safe_redirect(admin_url('admin.php?page=qailt-import-export&qailt_status=imported&count=' . (int) $count));
        exit;
    }

    public static function prune_logs() {
        self::require_cap();
        check_admin_referer('qailt_prune_logs');
        $repo = new QAILT_Repository();
        $settings = QAILT_Plugin::settings();
        $repo->prune_logs((int) $settings['log_retention_days']);
        wp_safe_redirect(admin_url('admin.php?page=qailt-logs&qailt_status=pruned'));
        exit;
    }

    private static function require_cap() {
        if (!current_user_can('manage_options')) wp_die('Insufficient permissions.');
    }

    private static function notice() {
        if (empty($_GET['qailt_status'])) return;
        $status = sanitize_key($_GET['qailt_status']);
        $messages = [
            'saved' => 'Saved.',
            'deleted' => 'Deleted.',
            'imported' => 'Imported profiles.',
            'pruned' => 'Old logs pruned.',
            'test_ok' => 'Connection test passed.',
            'test_failed' => 'Connection test failed.',
            'error' => 'Unable to save. Check Terminal ID uniqueness and format.',
        ];
        if (!isset($messages[$status])) return;
        $class = $status === 'error' ? 'notice-error' : 'notice-success';
        if ($status === 'test_failed') $class = 'notice-warning';
        $detail = !empty($_GET['qailt_message']) ? ' ' . sanitize_text_field(wp_unslash($_GET['qailt_message'])) : '';
        echo '<div class="notice ' . esc_attr($class) . '"><p>' . esc_html($messages[$status] . $detail) . '</p></div>';
    }

    private static function text($name, $label, $value, $placeholder = '') {
        echo '<label class="qailt-field"><span>' . esc_html($label) . '</span><input type="text" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '" placeholder="' . esc_attr($placeholder) . '"></label>';
    }

    private static function password($name, $label, $value) {
        $placeholder = $value ? 'Saved. Leave blank to keep current key.' : '';
        echo '<label class="qailt-field"><span>' . esc_html($label) . '</span><input type="password" name="' . esc_attr($name) . '" value="" placeholder="' . esc_attr($placeholder) . '" autocomplete="new-password"></label>';
    }

    private static function textarea($name, $label, $value, $rows = 6) {
        echo '<label class="qailt-field qailt-field-full">';
        if ($label !== '') echo '<span>' . esc_html($label) . '</span>';
        echo '<textarea name="' . esc_attr($name) . '" rows="' . esc_attr($rows) . '">' . esc_textarea($value) . '</textarea></label>';
    }

    private static function select($name, $label, $value, $options) {
        echo '<label class="qailt-field"><span>' . esc_html($label) . '</span><select name="' . esc_attr($name) . '">';
        foreach ($options as $key => $label_text) {
            $option_value = is_int($key) ? $label_text : $key;
            echo '<option value="' . esc_attr($option_value) . '" ' . selected((string) $value, (string) $option_value, false) . '>' . esc_html($label_text) . '</option>';
        }
        echo '</select></label>';
    }

    private static function checkbox($name, $label, $value) {
        echo '<label class="qailt-check"><input type="checkbox" name="' . esc_attr($name) . '" value="1" ' . checked((int) $value, 1, false) . '> ' . esc_html($label) . '</label>';
    }

    private static function action_checkbox($value, $label, $enabled) {
        echo '<label class="qailt-check"><input type="checkbox" name="settings[enabled_actions][]" value="' . esc_attr($value) . '" ' . checked(in_array($value, $enabled, true), true, false) . '> ' . esc_html($label) . '</label>';
    }

    private static function constant_status() {
        $constants = ['QAILT_OPENAI_API_KEY','QAILT_ANTHROPIC_API_KEY','QAILT_DEEPSEEK_API_KEY','QAILT_OPENROUTER_API_KEY','QAILT_CUSTOM_API_KEY','QAILT_CUSTOM_API_ENDPOINT','QAILT_OLLAMA_ENDPOINT'];
        $defined = array_values(array_filter($constants, function ($constant) {
            return defined($constant) && constant($constant) !== '';
        }));
        return $defined ? implode(', ', $defined) : 'none';
    }

    private static function default_system_prompt() {
        return "你是一个 AI 学习终端模拟器。你的任务不是实际执行代码，而是基于当前学习领域的规则，尽可能准确地模拟用户输入的结果，并提供教学式反馈。\n\n你必须遵守：\n1. 不要声称你真实执行了代码。\n2. 如果结果不确定，请明确说明不确定。\n3. 不要自动修正用户输入后再给出结果，除非明确标注“如果修正后，可能结果是……”。\n4. 如果用户输入包含危险操作、系统命令、网络请求、文件读写或真实凭证，请不要模拟执行危险行为，只解释风险。\n5. 输出应适合当前学习者水平。";
    }
}
