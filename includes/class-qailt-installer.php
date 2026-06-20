<?php
if (!defined('ABSPATH')) exit;

class QAILT_Installer {
    public static function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $terminals = $wpdb->prefix . 'ailt_terminals';
        $logs = $wpdb->prefix . 'ailt_logs';

        dbDelta("CREATE TABLE {$terminals} (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            terminal_id varchar(100) NOT NULL,
            name varchar(255) NOT NULL,
            description text NULL,
            type varchar(50) NOT NULL DEFAULT 'Custom',
            status varchar(20) NOT NULL DEFAULT 'draft',
            provider varchar(50) NOT NULL DEFAULT '',
            model varchar(100) NOT NULL DEFAULT '',
            temperature float NOT NULL DEFAULT 0.2,
            max_tokens int unsigned NOT NULL DEFAULT 1200,
            timeout int unsigned NOT NULL DEFAULT 30,
            system_prompt longtext NULL,
            output_schema longtext NULL,
            settings longtext NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY terminal_id (terminal_id),
            KEY status (status),
            KEY type (type)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$logs} (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint unsigned NULL,
            terminal_id varchar(100) NOT NULL,
            lesson_id varchar(100) NULL,
            exercise_id varchar(100) NULL,
            action varchar(50) NOT NULL,
            user_input longtext NULL,
            ai_response longtext NULL,
            model varchar(100) NULL,
            tokens_input int unsigned NULL,
            tokens_output int unsigned NULL,
            latency_ms int unsigned NULL,
            ip_hash varchar(100) NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY terminal_id (terminal_id),
            KEY user_id (user_id),
            KEY created_at (created_at),
            KEY ip_hash (ip_hash)
        ) {$charset_collate};");

        if (!get_option('qailt_settings')) {
            QAILT_Plugin::update_settings(QAILT_Plugin::default_settings());
        }

        update_option('qailt_db_version', QAILT_DB_VERSION, false);
        if (!wp_next_scheduled('qailt_daily_prune_logs')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'qailt_daily_prune_logs');
        }
        self::seed_profiles();
    }

    public static function uninstall() {
        if (!defined('WP_UNINSTALL_PLUGIN')) return;
        wp_clear_scheduled_hook('qailt_daily_prune_logs');
    }

    private static function seed_profiles() {
        $repo = new QAILT_Repository();
        if ($repo->count_terminals() > 0) return;

        $profiles = [
            [
                'terminal_id' => 'python_beginner',
                'name' => 'Python Beginner Terminal',
                'description' => '适合零基础用户学习 Python 变量、条件判断、循环和函数。',
                'type' => 'Python',
                'status' => 'active',
                'settings' => [
                    'learner_level' => 'Beginner',
                    'feedback_style' => 'Gentle Tutor',
                    'direct_answer_policy' => '先给提示，再给答案',
                    'feedback_language' => 'Chinese',
                    'show_confidence' => 1,
                    'show_disclaimer' => 1,
                    'show_reference_answer' => 0,
                    'save_practice_logs' => 1,
                    'example_input' => 'print("Hello AI")',
                    'example_output' => 'Hello AI',
                ],
                'system_prompt' => '你是一个 Python 学习终端模拟器。你不会真实执行代码，而是基于 Python 语法模拟运行结果，并用适合初学者的中文解释。',
            ],
            [
                'terminal_id' => 'skills_coach',
                'name' => 'Skills Coach Terminal',
                'description' => '帮助学习者检查 Skill 配置、工具边界、失败处理和教学反馈。',
                'type' => 'Skills',
                'status' => 'active',
                'settings' => [
                    'learner_level' => 'Intermediate',
                    'feedback_style' => 'Strict Reviewer',
                    'direct_answer_policy' => '先给提示，再给答案',
                    'feedback_language' => 'Chinese',
                    'show_confidence' => 1,
                    'show_disclaimer' => 1,
                    'show_reference_answer' => 0,
                    'save_practice_logs' => 1,
                    'example_input' => 'Use when users need to analyze prompts. First read references/prompting.md.',
                    'example_output' => '检查触发条件、依赖文件和失败处理。',
                ],
                'system_prompt' => '你是一个 Codex Skill 学习教练。你不会真实执行工具，而是模拟 Skill 的使用边界，检查说明是否清晰、失败处理是否充分，并给出可操作改进建议。',
            ],
        ];

        foreach ($profiles as $profile) {
            $repo->save_terminal($profile);
        }
    }
}
