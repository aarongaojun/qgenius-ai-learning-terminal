<?php
if (!defined('ABSPATH')) exit;

class QAILT_REST {
    public static function register_routes() {
        register_rest_route('ai-learning-terminal/v1', '/simulate', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'simulate'],
            'permission_callback' => [__CLASS__, 'can_simulate'],
            'args' => [
                'terminal_id' => ['required' => true],
                'action' => ['required' => true],
                'user_input' => ['required' => true],
            ],
        ]);
    }

    public static function can_simulate(WP_REST_Request $request) {
        $settings = QAILT_Plugin::settings();
        if (!is_user_logged_in() && empty($settings['allow_guests'])) {
            return new WP_Error('guests_disabled', '请登录后使用这个 AI 学习终端。', [
                'status' => 401,
                'login_url' => esc_url_raw($settings['login_url'] ?: wp_login_url()),
                'register_url' => esc_url_raw($settings['register_url'] ?: wp_registration_url()),
            ]);
        }

        $nonce = $request->get_header('X-WP-Nonce');
        if (is_user_logged_in() && !wp_verify_nonce($nonce, 'wp_rest')) {
            return new WP_Error('bad_nonce', 'Invalid request nonce.', ['status' => 403]);
        }

        $ip_check = self::check_ip_minute_limit((int) $settings['ip_minute_limit']);
        if (is_wp_error($ip_check)) return $ip_check;

        $daily_check = self::check_daily_limit(is_user_logged_in() ? (int) $settings['user_daily_limit'] : (int) $settings['guest_daily_limit']);
        if (is_wp_error($daily_check)) return $daily_check;

        return true;
    }

    public static function simulate(WP_REST_Request $request) {
        $settings = QAILT_Plugin::settings();
        $terminal_id = sanitize_key($request->get_param('terminal_id'));
        $action = sanitize_key($request->get_param('action'));
        $allowed_actions = ['simulate_run', 'debug', 'explain', 'hint', 'next_challenge', 'check_completion'];
        if (!in_array($action, $allowed_actions, true)) {
            return new WP_Error('invalid_action', 'Unsupported terminal action.', ['status' => 400]);
        }

        $user_input = (string) $request->get_param('user_input');
        $max_chars = max(100, (int) $settings['max_input_chars']);
        $input_length = function_exists('mb_strlen') ? mb_strlen($user_input) : strlen($user_input);
        if ($input_length > $max_chars) {
            return new WP_Error('input_too_long', 'Input is longer than the configured maximum.', ['status' => 400]);
        }

        $repo = new QAILT_Repository();
        $terminal = $repo->get_terminal($terminal_id);
        if (!$terminal || $terminal['status'] !== 'active') {
            return new WP_Error('terminal_not_found', 'Terminal profile not found or inactive.', ['status' => 404]);
        }
        $enabled_actions = $terminal['settings']['enabled_actions'] ?? ['simulate_run', 'debug', 'explain'];
        if (!in_array($action, (array) $enabled_actions, true)) {
            return new WP_Error('disabled_action', 'This action is disabled for the terminal profile.', ['status' => 403]);
        }

        $started = microtime(true);
        $client = new QAILT_AI_Client();
        $result = $client->simulate($terminal, $action, $user_input, [
            'lesson_id' => sanitize_text_field($request->get_param('lesson_id')),
            'exercise_id' => sanitize_text_field($request->get_param('exercise_id')),
        ]);
        $latency_ms = (int) round((microtime(true) - $started) * 1000);

        if (is_wp_error($result)) {
            return $result;
        }

        if (!empty($terminal['settings']['save_practice_logs'])) {
            QAILT_Logger::record([
                'terminal_id' => $terminal_id,
                'lesson_id' => $request->get_param('lesson_id'),
                'exercise_id' => $request->get_param('exercise_id'),
                'action' => $action,
                'user_input' => $user_input,
                'ai_response' => $result['data'],
                'model' => $terminal['model'] ?: $settings['default_model'],
                'tokens_input' => $result['usage']['tokens_input'] ?? null,
                'tokens_output' => $result['usage']['tokens_output'] ?? null,
                'latency_ms' => $latency_ms,
            ]);
        }

        self::increment_counters();
        return rest_ensure_response([
            'success' => true,
            'data' => $result['data'],
            'latency_ms' => $latency_ms,
        ]);
    }

    private static function check_ip_minute_limit($limit) {
        if ($limit <= 0) return true;
        $key = 'qailt_ip_' . QAILT_Repository::ip_hash();
        $count = (int) get_transient($key);
        if ($count >= $limit) {
            return new WP_Error('rate_limited', '操作有点频繁，请稍等一分钟后再试。', ['status' => 429]);
        }
        return true;
    }

    private static function check_daily_limit($limit) {
        if ($limit <= 0) return true;
        $identity = is_user_logged_in() ? ('user_' . get_current_user_id()) : ('guest_' . QAILT_Repository::ip_hash());
        $key = 'qailt_day_' . gmdate('Ymd') . '_' . md5($identity);
        $count = (int) get_transient($key);
        if ($count >= $limit) {
            return new WP_Error('daily_limited', '今天的练习次数已经用完，请明天再来继续练习。', ['status' => 429]);
        }
        return true;
    }

    private static function increment_counters() {
        $settings = QAILT_Plugin::settings();
        $ip_key = 'qailt_ip_' . QAILT_Repository::ip_hash();
        $ip_count = (int) get_transient($ip_key);
        set_transient($ip_key, $ip_count + 1, MINUTE_IN_SECONDS);

        $identity = is_user_logged_in() ? ('user_' . get_current_user_id()) : ('guest_' . QAILT_Repository::ip_hash());
        $day_key = 'qailt_day_' . gmdate('Ymd') . '_' . md5($identity);
        $day_count = (int) get_transient($day_key);
        set_transient($day_key, $day_count + 1, DAY_IN_SECONDS);
    }
}
