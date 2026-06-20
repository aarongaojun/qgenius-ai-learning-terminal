<?php
if (!defined('ABSPATH')) exit;

class QAILT_Repository {
    private $terminals_table;
    private $logs_table;

    public function __construct() {
        global $wpdb;
        $this->terminals_table = $wpdb->prefix . 'ailt_terminals';
        $this->logs_table = $wpdb->prefix . 'ailt_logs';
    }

    public function count_terminals() {
        global $wpdb;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$this->terminals_table}");
    }

    public function get_terminals($status = '') {
        global $wpdb;
        if ($status) {
            return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->terminals_table} WHERE status = %s ORDER BY updated_at DESC", $status), ARRAY_A);
        }
        return $wpdb->get_results("SELECT * FROM {$this->terminals_table} ORDER BY updated_at DESC", ARRAY_A);
    }

    public function get_terminal($terminal_id) {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->terminals_table} WHERE terminal_id = %s", $terminal_id), ARRAY_A);
        return $row ? $this->decode_terminal($row) : null;
    }

    public function get_terminal_by_id($id) {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->terminals_table} WHERE id = %d", $id), ARRAY_A);
        return $row ? $this->decode_terminal($row) : null;
    }

    public function save_terminal($data) {
        global $wpdb;
        $now = current_time('mysql');
        $terminal_id = $this->sanitize_terminal_id($data['terminal_id'] ?? '');
        if (!$terminal_id) {
            return new WP_Error('invalid_terminal_id', 'Terminal ID must contain lowercase letters, numbers, underscores or hyphens.');
        }

        $settings = $this->normalize_settings($data['settings'] ?? [], $data);
        $row = [
            'terminal_id' => $terminal_id,
            'name' => sanitize_text_field($data['name'] ?? ''),
            'description' => sanitize_textarea_field($data['description'] ?? ''),
            'type' => sanitize_text_field($data['type'] ?? 'Custom'),
            'status' => sanitize_key($data['status'] ?? 'draft'),
            'provider' => sanitize_key($data['provider'] ?? ''),
            'model' => sanitize_text_field($data['model'] ?? ''),
            'temperature' => (float) ($data['temperature'] ?? 0.2),
            'max_tokens' => max(1, (int) ($data['max_tokens'] ?? 1200)),
            'timeout' => max(1, (int) ($data['timeout'] ?? 30)),
            'system_prompt' => wp_kses_post($data['system_prompt'] ?? ''),
            'output_schema' => wp_json_encode($data['output_schema'] ?? QAILT_Plugin::output_schema(), JSON_UNESCAPED_UNICODE),
            'settings' => wp_json_encode($settings, JSON_UNESCAPED_UNICODE),
            'updated_at' => $now,
        ];

        $existing = $this->get_terminal($terminal_id);
        if ($existing && empty($data['id'])) {
            return new WP_Error('duplicate_terminal_id', 'Terminal ID already exists.');
        }

        if (!empty($data['id'])) {
            $id = (int) $data['id'];
            $current = $this->get_terminal_by_id($id);
            if (!$current) return new WP_Error('not_found', 'Terminal not found.');
            $duplicate = $this->get_terminal($terminal_id);
            if ($duplicate && (int) $duplicate['id'] !== $id) {
                return new WP_Error('duplicate_terminal_id', 'Terminal ID already exists.');
            }
            $wpdb->update($this->terminals_table, $row, ['id' => $id]);
            return $id;
        }

        $row['created_at'] = $now;
        $wpdb->insert($this->terminals_table, $row);
        return (int) $wpdb->insert_id;
    }

    public function delete_terminal($id) {
        global $wpdb;
        return $wpdb->delete($this->terminals_table, ['id' => (int) $id]);
    }

    public function log($data) {
        global $wpdb;
        $settings = QAILT_Plugin::settings();
        if (($settings['log_mode'] ?? 'full') === 'none') {
            return;
        }
        $save_payload = ($settings['log_mode'] ?? 'full') === 'full';
        $wpdb->insert($this->logs_table, [
            'user_id' => get_current_user_id() ?: null,
            'terminal_id' => sanitize_text_field($data['terminal_id'] ?? ''),
            'lesson_id' => sanitize_text_field($data['lesson_id'] ?? ''),
            'exercise_id' => sanitize_text_field($data['exercise_id'] ?? ''),
            'action' => sanitize_key($data['action'] ?? ''),
            'user_input' => ($save_payload && !empty($settings['save_user_input'])) ? wp_kses_post($data['user_input'] ?? '') : null,
            'ai_response' => ($save_payload && !empty($settings['save_ai_response'])) ? wp_json_encode($data['ai_response'] ?? [], JSON_UNESCAPED_UNICODE) : null,
            'model' => sanitize_text_field($data['model'] ?? ''),
            'tokens_input' => isset($data['tokens_input']) ? (int) $data['tokens_input'] : null,
            'tokens_output' => isset($data['tokens_output']) ? (int) $data['tokens_output'] : null,
            'latency_ms' => isset($data['latency_ms']) ? (int) $data['latency_ms'] : null,
            'ip_hash' => self::ip_hash(),
            'created_at' => current_time('mysql'),
        ]);
    }

    public function get_logs($limit = 100, $filters = []) {
        global $wpdb;
        $where = ['1=1'];
        $params = [];
        if (!empty($filters['terminal_id'])) {
            $where[] = 'terminal_id = %s';
            $params[] = sanitize_text_field($filters['terminal_id']);
        }
        if (!empty($filters['action'])) {
            $where[] = 'action = %s';
            $params[] = sanitize_key($filters['action']);
        }
        if (!empty($filters['date_from'])) {
            $where[] = 'created_at >= %s';
            $params[] = sanitize_text_field($filters['date_from']) . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'created_at <= %s';
            $params[] = sanitize_text_field($filters['date_to']) . ' 23:59:59';
        }
        $sql = "SELECT * FROM {$this->logs_table} WHERE " . implode(' AND ', $where) . " ORDER BY created_at DESC LIMIT %d";
        $params[] = max(1, (int) $limit);
        return $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
    }

    public function usage_summary($filters = []) {
        global $wpdb;
        $where = ['1=1'];
        $params = [];
        if (!empty($filters['terminal_id'])) {
            $where[] = 'terminal_id = %s';
            $params[] = sanitize_text_field($filters['terminal_id']);
        }
        if (!empty($filters['action'])) {
            $where[] = 'action = %s';
            $params[] = sanitize_key($filters['action']);
        }
        if (!empty($filters['date_from'])) {
            $where[] = 'created_at >= %s';
            $params[] = sanitize_text_field($filters['date_from']) . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'created_at <= %s';
            $params[] = sanitize_text_field($filters['date_to']) . ' 23:59:59';
        }
        $sql = "SELECT COUNT(*) AS requests, COALESCE(SUM(tokens_input), 0) AS tokens_input, COALESCE(SUM(tokens_output), 0) AS tokens_output, COALESCE(AVG(latency_ms), 0) AS avg_latency_ms FROM {$this->logs_table} WHERE " . implode(' AND ', $where);
        return $wpdb->get_row($params ? $wpdb->prepare($sql, $params) : $sql, ARRAY_A);
    }

    public function get_user_logs($user_id, $limit = 20, $terminal_id = '') {
        global $wpdb;
        $where = ['user_id = %d'];
        $params = [(int) $user_id];
        if ($terminal_id !== '') {
            $where[] = 'terminal_id = %s';
            $params[] = sanitize_text_field($terminal_id);
        }
        $sql = "SELECT * FROM {$this->logs_table} WHERE " . implode(' AND ', $where) . " ORDER BY created_at DESC LIMIT %d";
        $params[] = max(1, (int) $limit);
        return $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
    }

    public function delete_user_logs($user_id, $terminal_id = '') {
        global $wpdb;
        $where = ['user_id' => (int) $user_id];
        if ($terminal_id !== '') {
            $where['terminal_id'] = sanitize_text_field($terminal_id);
        }
        return $wpdb->delete($this->logs_table, $where);
    }

    public function prune_logs($days) {
        global $wpdb;
        $days = max(1, (int) $days);
        $cutoff = gmdate('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS);
        return $wpdb->query($wpdb->prepare("DELETE FROM {$this->logs_table} WHERE created_at < %s", $cutoff));
    }

    public function export_profiles() {
        $rows = $this->get_terminals();
        return array_map([$this, 'decode_terminal'], $rows);
    }

    public function export_profile($id) {
        $profile = $this->get_terminal_by_id((int) $id);
        if (!$profile) return null;
        unset($profile['id'], $profile['created_at'], $profile['updated_at']);
        return $profile;
    }

    public function import_profiles($profiles, $strategy = 'overwrite') {
        $result = ['imported' => 0, 'skipped' => 0, 'copied' => 0, 'errors' => 0];
        foreach ((array) $profiles as $profile) {
            if (!is_array($profile) || empty($profile['terminal_id'])) {
                $result['errors']++;
                continue;
            }
            $existing = $this->get_terminal($profile['terminal_id']);
            if ($existing && $strategy === 'skip') {
                $result['skipped']++;
                continue;
            }
            if ($existing && $strategy === 'copy') {
                unset($profile['id']);
                $profile['terminal_id'] = $this->next_copy_terminal_id($profile['terminal_id']);
                $profile['name'] = trim(($profile['name'] ?? $profile['terminal_id']) . ' Copy');
                $result['copied']++;
            } elseif ($existing) {
                $profile['id'] = $existing['id'];
            }
            $saved = $this->save_terminal($profile);
            if (is_wp_error($saved)) {
                $result['errors']++;
            } else {
                $result['imported']++;
            }
        }
        return $result;
    }

    public function decode_terminal($row) {
        if (!$row) return null;
        $row['settings'] = json_decode($row['settings'] ?? '{}', true) ?: [];
        $row['output_schema'] = json_decode($row['output_schema'] ?? '{}', true) ?: QAILT_Plugin::output_schema();
        return $row;
    }

    public function sanitize_terminal_id($id) {
        $id = strtolower(trim((string) $id));
        return preg_match('/^[a-z0-9_-]+$/', $id) ? $id : '';
    }

    private function next_copy_terminal_id($terminal_id) {
        $base = $this->sanitize_terminal_id($terminal_id) ?: 'terminal';
        $candidate = $base . '_copy';
        $i = 2;
        while ($this->get_terminal($candidate)) {
            $candidate = $base . '_copy_' . $i;
            $i++;
        }
        return $candidate;
    }

    private function normalize_settings($settings, $data = []) {
        $defaults = [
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
        ];
        if (isset($settings['enabled_actions']) && !is_array($settings['enabled_actions'])) {
            $settings['enabled_actions'] = array_filter(array_map('trim', explode(',', (string) $settings['enabled_actions'])));
        }
        if (isset($settings['enabled_actions']) && is_array($settings['enabled_actions'])) {
            $allowed = ['simulate_run', 'debug', 'explain', 'hint', 'next_challenge', 'check_completion'];
            $settings['enabled_actions'] = array_values(array_intersect($allowed, array_map('sanitize_key', $settings['enabled_actions'])));
        }
        foreach (['learner_level', 'feedback_style', 'direct_answer_policy', 'feedback_language'] as $key) {
            if (isset($data[$key]) && !isset($settings[$key])) {
                $settings[$key] = sanitize_text_field($data[$key]);
            }
        }
        return wp_parse_args(is_array($settings) ? $settings : [], $defaults);
    }

    public static function ip_hash() {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        return hash_hmac('sha256', $ip, wp_salt('auth'));
    }
}
