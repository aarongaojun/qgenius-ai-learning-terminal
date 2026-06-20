<?php
if (!defined('ABSPATH')) exit;

class QAILT_Shortcode {
    public static function register() {
        add_shortcode('ai_learning_terminal', [__CLASS__, 'render']);
        add_shortcode('ai_learning_terminal_history', [__CLASS__, 'render_history']);
    }

    public static function render($atts) {
        $atts = shortcode_atts([
            'id' => '',
            'height' => '420',
            'theme' => 'dark',
            'show_title' => 'true',
            'default_code' => '',
            'exercise_id' => '',
            'lesson_id' => '',
        ], $atts, 'ai_learning_terminal');

        $repo = new QAILT_Repository();
        $terminal = $repo->get_terminal(sanitize_key($atts['id']));
        if (!$terminal || $terminal['status'] !== 'active') {
            return '<div class="qailt-error">' . esc_html__('AI Learning Terminal profile not found.', 'qgenius-ai-learning-terminal') . '</div>';
        }

        $mode = self::codemirror_mode($terminal['type']);
        $script_deps = [];
        if (function_exists('wp_enqueue_code_editor')) {
            wp_enqueue_code_editor(['type' => self::mime_type($terminal['type'])]);
        }
        if (wp_script_is('wp-codemirror', 'registered')) {
            $script_deps[] = 'wp-codemirror';
        }
        wp_enqueue_style('qailt-public', QAILT_PLUGIN_URL . 'public/css/terminal.css', [], QAILT_VERSION);
        wp_enqueue_script('qailt-public', QAILT_PLUGIN_URL . 'public/js/terminal.js', $script_deps, QAILT_VERSION, true);
        wp_localize_script('qailt-public', 'QAILT', [
            'restUrl' => esc_url_raw(rest_url('ai-learning-terminal/v1/simulate')),
            'nonce' => wp_create_nonce('wp_rest'),
            'i18n' => [
                'running' => 'AI 正在模拟...',
                'run' => '模拟运行',
                'debug' => '帮我纠错',
                'explain' => '解释代码',
                'copy' => '复制',
                'copied' => '已复制',
                'reset' => '重置',
                'error' => '请求失败',
            ],
        ]);

        $default_code = $atts['default_code'] ?: ($terminal['settings']['example_input'] ?? '');
        $enabled_actions = array_values((array) ($terminal['settings']['enabled_actions'] ?? ['simulate_run', 'debug', 'explain']));
        $reference_answer = !empty($terminal['settings']['show_reference_answer']) ? ($terminal['settings']['reference_answer'] ?? '') : '';
        $id = 'qailt-' . wp_generate_uuid4();
        $height = max(220, (int) $atts['height']);
        $theme = $atts['theme'] === 'light' ? 'light' : 'dark';
        $show_title = filter_var($atts['show_title'], FILTER_VALIDATE_BOOLEAN);

        ob_start();
        ?>
        <div id="<?php echo esc_attr($id); ?>" class="qailt-terminal qailt-theme-<?php echo esc_attr($theme); ?>" data-terminal-id="<?php echo esc_attr($terminal['terminal_id']); ?>" data-lesson-id="<?php echo esc_attr($atts['lesson_id']); ?>" data-exercise-id="<?php echo esc_attr($atts['exercise_id']); ?>" data-default-code="<?php echo esc_attr($default_code); ?>" data-editor-mode="<?php echo esc_attr($mode); ?>" data-reference-answer="<?php echo esc_attr($reference_answer); ?>">
            <?php if ($show_title): ?>
                <div class="qailt-header">
                    <div>
                        <h3><?php echo esc_html($terminal['name']); ?></h3>
                        <?php if (!empty($terminal['description'])): ?>
                            <p><?php echo esc_html($terminal['description']); ?></p>
                        <?php endif; ?>
                    </div>
                    <span class="qailt-badge">Simulated by AI</span>
                </div>
            <?php endif; ?>
            <?php if (!empty($terminal['settings']['show_disclaimer'])): ?>
                <div class="qailt-disclaimer">这是 AI 模拟终端，不是真实代码执行环境。结果可能与真实运行不同。</div>
            <?php endif; ?>
            <div class="qailt-editor-wrap">
                <textarea class="qailt-input" style="min-height: <?php echo esc_attr($height); ?>px;"><?php echo esc_textarea($default_code); ?></textarea>
            </div>
            <div class="qailt-toolbar">
                <?php if (in_array('simulate_run', $enabled_actions, true)): ?><button type="button" class="qailt-action qailt-primary" data-action="simulate_run">模拟运行</button><?php endif; ?>
                <?php if (in_array('debug', $enabled_actions, true)): ?><button type="button" class="qailt-action" data-action="debug">帮我纠错</button><?php endif; ?>
                <?php if (in_array('explain', $enabled_actions, true)): ?><button type="button" class="qailt-action" data-action="explain">解释代码</button><?php endif; ?>
                <?php if (in_array('hint', $enabled_actions, true)): ?><button type="button" class="qailt-action" data-action="hint">给我提示</button><?php endif; ?>
                <?php if (in_array('next_challenge', $enabled_actions, true)): ?><button type="button" class="qailt-action" data-action="next_challenge">生成下一题</button><?php endif; ?>
                <?php if (in_array('check_completion', $enabled_actions, true)): ?><button type="button" class="qailt-action" data-action="check_completion">检查完成度</button><?php endif; ?>
                <?php if ($reference_answer !== ''): ?><button type="button" class="qailt-reference-toggle">参考答案</button><?php endif; ?>
                <button type="button" class="qailt-copy-code">复制代码</button>
                <button type="button" class="qailt-reset">重置</button>
            </div>
            <?php if ($reference_answer !== ''): ?>
                <div class="qailt-reference" hidden>
                    <div class="qailt-section-title">参考答案</div>
                    <pre><?php echo esc_html($reference_answer); ?></pre>
                </div>
            <?php endif; ?>
            <div class="qailt-result" hidden>
                <div class="qailt-result-grid">
                    <section>
                        <div class="qailt-section-head"><span class="qailt-section-title">模拟输出</span><?php self::copy_icon('qailt-copy-output', '复制输出'); ?></div>
                        <pre class="qailt-stdout"></pre>
                        <pre class="qailt-stderr"></pre>
                    </section>
                    <section>
                        <div class="qailt-section-head"><span class="qailt-section-title qailt-explanation-title">AI 解释</span><?php self::copy_icon('qailt-copy-explanation', '复制解释'); ?></div>
                        <div class="qailt-summary"></div>
                        <ol class="qailt-steps"></ol>
                        <div class="qailt-feedback"></div>
                        <div class="qailt-auth-actions" hidden></div>
                        <div class="qailt-corrected-wrap" hidden>
                            <div class="qailt-section-title">修正示例</div>
                            <pre class="qailt-corrected"></pre>
                        </div>
                    </section>
                </div>
                <div class="qailt-next"></div>
                <div class="qailt-meta">
                    <span class="qailt-confidence"></span>
                    <button type="button" class="qailt-retry" hidden>重试</button>
                    <?php self::copy_icon('qailt-copy-feedback', '复制反馈'); ?>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function render_history($atts) {
        $atts = shortcode_atts([
            'limit' => '20',
            'terminal_id' => '',
            'show_input' => 'true',
            'show_response' => 'false',
            'allow_clear' => 'true',
        ], $atts, 'ai_learning_terminal_history');

        if (!is_user_logged_in()) {
            return '<div class="qailt-history qailt-history-empty">请登录后查看练习历史。</div>';
        }

        wp_enqueue_style('qailt-public', QAILT_PLUGIN_URL . 'public/css/terminal.css', [], QAILT_VERSION);
        $repo = new QAILT_Repository();
        $logs = $repo->get_user_logs(get_current_user_id(), (int) $atts['limit'], sanitize_text_field($atts['terminal_id']));
        $show_input = filter_var($atts['show_input'], FILTER_VALIDATE_BOOLEAN);
        $show_response = filter_var($atts['show_response'], FILTER_VALIDATE_BOOLEAN);
        $allow_clear = filter_var($atts['allow_clear'], FILTER_VALIDATE_BOOLEAN);
        $terminal_id = sanitize_text_field($atts['terminal_id']);

        ob_start();
        ?>
        <div class="qailt-history">
            <div class="qailt-history-head">
                <h3>练习历史</h3>
                <div class="qailt-history-actions">
                    <span><?php echo esc_html(count($logs)); ?> 条记录</span>
                    <?php if ($allow_clear && $logs): ?>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('确认清除这些练习记录？此操作不可撤销。');">
                            <?php wp_nonce_field('qailt_clear_my_history'); ?>
                            <input type="hidden" name="action" value="qailt_clear_my_history">
                            <input type="hidden" name="terminal_id" value="<?php echo esc_attr($terminal_id); ?>">
                            <input type="hidden" name="redirect_to" value="<?php echo esc_url(get_permalink()); ?>">
                            <button type="submit" class="qailt-history-clear">清除记录</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (!$logs): ?>
                <div class="qailt-history-empty">暂无练习记录。</div>
            <?php endif; ?>
            <?php foreach ($logs as $log): ?>
                <article class="qailt-history-item">
                    <div class="qailt-history-meta">
                        <strong><?php echo esc_html($log['terminal_id']); ?></strong>
                        <span><?php echo esc_html($log['action']); ?></span>
                        <time><?php echo esc_html($log['created_at']); ?></time>
                    </div>
                    <?php if ($show_input && $log['user_input'] !== null && $log['user_input'] !== ''): ?>
                        <details>
                            <summary>查看输入</summary>
                            <pre><?php echo esc_html($log['user_input']); ?></pre>
                        </details>
                    <?php endif; ?>
                    <?php if ($show_response && $log['ai_response'] !== null && $log['ai_response'] !== ''): ?>
                        <details>
                            <summary>查看反馈</summary>
                            <pre><?php echo esc_html($log['ai_response']); ?></pre>
                        </details>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function codemirror_mode($type) {
        switch (strtolower((string) $type)) {
            case 'python':
                return 'python';
            case 'javascript':
                return 'javascript';
            case 'sql':
                return 'sql';
            case 'shell':
            case 'git':
                return 'shell';
            case 'skills':
            case 'agent':
                return 'yaml';
            case 'prompt':
                return 'markdown';
            default:
                return 'text';
        }
    }

    private static function copy_icon($class, $label) {
        ?>
        <span class="<?php echo esc_attr($class); ?> qailt-icon-button" role="button" tabindex="0" aria-label="<?php echo esc_attr($label); ?>" title="<?php echo esc_attr($label); ?>">
            <svg class="qailt-copy-svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                <rect x="9" y="7" width="10" height="12" rx="2" fill="none"></rect>
                <path d="M5 15V5a2 2 0 0 1 2-2h8" fill="none"></path>
            </svg>
        </span>
        <?php
    }

    private static function mime_type($type) {
        switch (strtolower((string) $type)) {
            case 'python':
                return 'text/x-python';
            case 'javascript':
                return 'text/javascript';
            case 'sql':
                return 'text/x-sql';
            case 'shell':
            case 'git':
                return 'text/x-sh';
            case 'skills':
            case 'agent':
                return 'text/x-yaml';
            case 'prompt':
                return 'text/markdown';
            default:
                return 'text/plain';
        }
    }
}
