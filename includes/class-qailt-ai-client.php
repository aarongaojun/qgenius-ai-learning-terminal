<?php
if (!defined('ABSPATH')) exit;

class QAILT_AI_Client {
    public function test_provider($provider) {
        $settings = QAILT_Plugin::settings();
        $provider = sanitize_key($provider);
        switch ($provider) {
            case 'openai':
                return $this->test_get('https://api.openai.com/v1/models', $settings['openai_api_key'], 'OpenAI');
            case 'deepseek':
                return $this->test_get('https://api.deepseek.com/models', $settings['deepseek_api_key'], 'DeepSeek');
            case 'openrouter':
                return $this->test_get('https://openrouter.ai/api/v1/models', $settings['openrouter_api_key'], 'OpenRouter');
            case 'ollama':
                return $this->test_get(trailingslashit($settings['ollama_endpoint']) . 'api/tags', '', 'Ollama');
            case 'custom':
                return $this->test_get($settings['custom_api_endpoint'], $settings['custom_api_key'], 'Custom API');
            case 'anthropic':
                return new WP_Error('unsupported_test', 'Anthropic does not provide a no-cost connection test in this plugin yet. The key will be used only when a terminal request is made.');
            default:
                return new WP_Error('invalid_provider', 'Unknown provider.');
        }
    }

    public function simulate($terminal, $action, $user_input, $context = []) {
        $settings = QAILT_Plugin::settings();
        $provider = $terminal['provider'] ?: $settings['default_provider'];
        $model = $terminal['model'] ?: $settings['default_model'];
        $temperature = isset($terminal['temperature']) ? (float) $terminal['temperature'] : (float) $settings['default_temperature'];
        $max_tokens = isset($terminal['max_tokens']) ? (int) $terminal['max_tokens'] : (int) $settings['default_max_tokens'];
        $timeout = isset($terminal['timeout']) ? (int) $terminal['timeout'] : (int) $settings['timeout'];
        $messages = $this->build_messages($terminal, $action, $user_input, $context);

        switch ($provider) {
            case 'deepseek':
                return $this->chat_completions('https://api.deepseek.com/chat/completions', $settings['deepseek_api_key'], $model, $messages, $temperature, $max_tokens, $timeout);
            case 'openrouter':
                return $this->chat_completions('https://openrouter.ai/api/v1/chat/completions', $settings['openrouter_api_key'], $model, $messages, $temperature, $max_tokens, $timeout, [
                    'HTTP-Referer' => home_url('/'),
                    'X-Title' => get_bloginfo('name'),
                ]);
            case 'anthropic':
                return $this->anthropic($settings['anthropic_api_key'], $model, $messages, $temperature, $max_tokens, $timeout);
            case 'ollama':
                return $this->chat_completions(trailingslashit($settings['ollama_endpoint']) . 'v1/chat/completions', '', $model, $messages, $temperature, $max_tokens, $timeout);
            case 'custom':
                return $this->chat_completions($settings['custom_api_endpoint'], $settings['custom_api_key'], $model, $messages, $temperature, $max_tokens, $timeout);
            case 'openai':
            default:
                return $this->chat_completions('https://api.openai.com/v1/chat/completions', $settings['openai_api_key'], $model, $messages, $temperature, $max_tokens, $timeout);
        }
    }

    private function build_messages($terminal, $action, $user_input, $context) {
        $profile_settings = $terminal['settings'] ?? [];
        $system = "你是 AI Learning Terminal 的模拟引擎。你的任务不是实际执行代码，而是基于当前学习领域的规则，尽可能准确地模拟用户输入的结果，并提供教学式反馈。\n\n";
        $system .= "必须遵守：\n";
        $system .= "1. 不要声称你真实执行了代码。\n";
        $system .= "2. 如果结果不确定，请明确说明不确定。\n";
        $system .= "3. 不要自动修正用户输入后再给出结果，除非明确标注修正后的可能结果。\n";
        $system .= "4. 如果用户输入包含危险操作、系统命令、网络请求、文件读写或真实凭证，不要模拟危险行为，只解释风险。\n";
        $system .= "5. 输出应适合当前学习者水平。\n";
        $system .= "6. 只返回严格 JSON，不要输出 JSON 之外的任何文字。\n\n";
        $system .= "当前终端配置：\n";
        $system .= "- 名称：" . ($terminal['name'] ?? '') . "\n";
        $system .= "- 类型：" . ($terminal['type'] ?? 'Custom') . "\n";
        $system .= "- 学习者水平：" . ($profile_settings['learner_level'] ?? 'Beginner') . "\n";
        $system .= "- 反馈风格：" . ($profile_settings['feedback_style'] ?? 'Gentle Tutor') . "\n";
        $system .= "- 答案策略：" . ($profile_settings['direct_answer_policy'] ?? '先给提示，再给答案') . "\n";
        $system .= "- 反馈语言：" . ($profile_settings['feedback_language'] ?? 'Chinese') . "\n\n";
        $context_fields = [
            'learning_goal' => '学习目标',
            'task_brief' => '任务说明',
            'evaluation_criteria' => '评价标准',
            'course_context' => '课程上下文',
            'completion_policy' => '完成判定规则',
        ];
        $context_text = '';
        foreach ($context_fields as $key => $label) {
            if (!empty($profile_settings[$key])) {
                $context_text .= $label . "：\n" . wp_strip_all_tags((string) $profile_settings[$key]) . "\n\n";
            }
        }
        if ($context_text !== '') {
            $system .= "教学上下文：\n" . $context_text;
        }
        if (!empty($terminal['system_prompt'])) {
            $system .= "Profile 系统提示词：\n" . wp_strip_all_tags($terminal['system_prompt']) . "\n\n";
        }
        if ($action === 'check_completion') {
            $system .= "当用户动作是 check_completion 时，请重点判断用户输入是否满足任务说明和评价标准。summary 应说明是否完成；learning_feedback 应列出达成点和缺失点；hint 应给出下一步改进；如果未完成，不要直接替用户完成全部答案，除非答案策略允许。\n\n";
        } elseif ($action === 'hint') {
            $system .= "当用户动作是 hint 时，优先给阶段性提示，不要直接给完整答案，除非答案策略允许。\n\n";
        } elseif ($action === 'next_challenge') {
            $system .= "当用户动作是 next_challenge 时，基于当前学习目标生成一题难度相邻的小练习，放在 next_challenge 字段中。\n\n";
        }
        $system .= "必须返回的 JSON schema：\n" . wp_json_encode(QAILT_Plugin::output_schema(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $system .= "\n\n字段类型要求：step_by_step_explanation 必须是字符串数组；confidence 只能是 high、medium 或 low；不要返回 HTML。";

        $user = "用户动作：{$action}\n";
        if (!empty($context['lesson_id'])) $user .= "lesson_id：" . sanitize_text_field($context['lesson_id']) . "\n";
        if (!empty($context['exercise_id'])) $user .= "exercise_id：" . sanitize_text_field($context['exercise_id']) . "\n";
        $user .= "\n用户输入：\n" . $user_input;

        return [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ];
    }

    private function chat_completions($endpoint, $api_key, $model, $messages, $temperature, $max_tokens, $timeout, $extra_headers = []) {
        if (!$endpoint) return new WP_Error('missing_endpoint', 'Custom API endpoint is not configured.');
        if (!$api_key && strpos($endpoint, '127.0.0.1') === false && strpos($endpoint, 'localhost') === false) {
            return new WP_Error('missing_api_key', 'API key is not configured for this provider.');
        }
        $headers = array_merge([
            'Content-Type' => 'application/json',
        ], $extra_headers);
        if ($api_key) $headers['Authorization'] = 'Bearer ' . $api_key;

        $response = wp_remote_post($endpoint, [
            'timeout' => $timeout,
            'headers' => $headers,
            'body' => wp_json_encode([
                'model' => $model,
                'messages' => $messages,
                'temperature' => $temperature,
                'max_tokens' => $max_tokens,
                'response_format' => ['type' => 'json_object'],
            ]),
        ]);

        return $this->parse_chat_response($response);
    }

    private function test_get($endpoint, $api_key, $label) {
        if (!$endpoint) return new WP_Error('missing_endpoint', $label . ' endpoint is not configured.');
        if (!$api_key && strpos($endpoint, '127.0.0.1') === false && strpos($endpoint, 'localhost') === false) {
            return new WP_Error('missing_api_key', $label . ' API key is not configured.');
        }
        $headers = ['Accept' => 'application/json'];
        if ($api_key) $headers['Authorization'] = 'Bearer ' . $api_key;
        $response = wp_remote_get($endpoint, [
            'timeout' => 15,
            'headers' => $headers,
        ]);
        if (is_wp_error($response)) return $response;
        $code = wp_remote_retrieve_response_code($response);
        if ($code >= 200 && $code < 300) {
            return [
                'success' => true,
                'message' => $label . ' connection test passed without model generation.',
                'status' => $code,
            ];
        }
        $body = json_decode(wp_remote_retrieve_body($response), true);
        return new WP_Error('connection_failed', $body['error']['message'] ?? ($label . ' returned HTTP ' . $code));
    }

    private function anthropic($api_key, $model, $messages, $temperature, $max_tokens, $timeout) {
        if (!$api_key) return new WP_Error('missing_api_key', 'Anthropic API key is not configured.');
        $system = $messages[0]['content'] ?? '';
        $user_messages = array_slice($messages, 1);
        $response = wp_remote_post('https://api.anthropic.com/v1/messages', [
            'timeout' => $timeout,
            'headers' => [
                'Content-Type' => 'application/json',
                'x-api-key' => $api_key,
                'anthropic-version' => '2023-06-01',
            ],
            'body' => wp_json_encode([
                'model' => $model,
                'system' => $system,
                'messages' => $user_messages,
                'temperature' => $temperature,
                'max_tokens' => $max_tokens,
            ]),
        ]);
        if (is_wp_error($response)) return $response;
        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300) {
            return new WP_Error('ai_request_failed', $body['error']['message'] ?? ('AI request failed with HTTP ' . $code));
        }
        $content = $body['content'][0]['text'] ?? '';
        return [
            'data' => $this->normalize_json($content),
            'usage' => [
                'tokens_input' => $body['usage']['input_tokens'] ?? null,
                'tokens_output' => $body['usage']['output_tokens'] ?? null,
            ],
        ];
    }

    private function parse_chat_response($response) {
        if (is_wp_error($response)) return $response;
        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300) {
            return new WP_Error('ai_request_failed', $body['error']['message'] ?? ('AI request failed with HTTP ' . $code));
        }
        $content = $body['choices'][0]['message']['content'] ?? '';
        return [
            'data' => $this->normalize_json($content),
            'usage' => [
                'tokens_input' => $body['usage']['prompt_tokens'] ?? null,
                'tokens_output' => $body['usage']['completion_tokens'] ?? null,
            ],
        ];
    }

    private function normalize_json($content) {
        $content = trim((string) $content);
        $content = preg_replace('/^```(?:json)?\s*/', '', $content);
        $content = preg_replace('/\s*```$/', '', $content);
        $decoded = json_decode($content, true);
        if (!is_array($decoded)) {
            $decoded = [
                'mode' => 'simulated_execution',
                'is_likely_runnable' => false,
                'confidence' => 'low',
                'simulated_stdout' => '',
                'simulated_stderr' => '',
                'summary' => 'AI 返回内容不是有效 JSON，已按文本反馈展示。',
                'step_by_step_explanation' => [],
                'learning_feedback' => $content,
                'hint' => '',
                'corrected_example' => '',
                'next_challenge' => '',
                'safety_note' => '',
            ];
        }
        return $this->normalize_schema($decoded);
    }

    private function normalize_schema($data) {
        $data = wp_parse_args(is_array($data) ? $data : [], [
            'mode' => 'simulated_execution',
            'is_likely_runnable' => false,
            'confidence' => 'medium',
            'simulated_stdout' => '',
            'simulated_stderr' => '',
            'summary' => '',
            'step_by_step_explanation' => [],
            'learning_feedback' => '',
            'hint' => '',
            'corrected_example' => '',
            'next_challenge' => '',
            'safety_note' => '',
        ]);

        $data['mode'] = 'simulated_execution';
        $data['is_likely_runnable'] = filter_var($data['is_likely_runnable'], FILTER_VALIDATE_BOOLEAN);
        $data['confidence'] = in_array($data['confidence'], ['high', 'medium', 'low'], true) ? $data['confidence'] : 'medium';

        foreach (['simulated_stdout', 'simulated_stderr', 'summary', 'learning_feedback', 'hint', 'corrected_example', 'next_challenge', 'safety_note'] as $key) {
            if (is_array($data[$key]) || is_object($data[$key])) {
                $data[$key] = wp_json_encode($data[$key], JSON_UNESCAPED_UNICODE);
            }
            $data[$key] = wp_strip_all_tags((string) $data[$key]);
        }

        if (!is_array($data['step_by_step_explanation'])) {
            $data['step_by_step_explanation'] = $data['step_by_step_explanation'] ? preg_split('/\r\n|\r|\n/', (string) $data['step_by_step_explanation']) : [];
        }
        $data['step_by_step_explanation'] = array_values(array_filter(array_map(function ($item) {
            if (is_array($item) || is_object($item)) {
                $item = wp_json_encode($item, JSON_UNESCAPED_UNICODE);
            }
            return trim(wp_strip_all_tags((string) $item));
        }, $data['step_by_step_explanation'])));

        return $data;
    }
}
