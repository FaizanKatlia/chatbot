<?php
/**
 * Plugin Name: AI Knowledge Chatbot
 * Plugin URI: https://your-domain.com
 * Description: AI-powered chatbot that answers questions based on your uploaded documents. Connects to a centralized AI service.
 * Version: 1.0.0
 * Author: Your Name
 * License: GPL v2 or later
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('AI_CHATBOT_PLUGIN_URL', plugin_dir_url(__FILE__));
define('AI_CHATBOT_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('AI_CHATBOT_VERSION', '1.0.0');

class AIChatbotPlugin {
    
    public function __construct() {
        add_action('init', array($this, 'init'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('wp_footer', array($this, 'add_chatbot_html'));
        add_action('wp_ajax_chatbot_query', array($this, 'handle_chat_request'));
        add_action('wp_ajax_nopriv_chatbot_query', array($this, 'handle_chat_request'));
        
        // Admin hooks
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'admin_init'));
        add_action('wp_ajax_upload_documents', array($this, 'handle_document_upload'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        
        // Plugin activation/deactivation
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
    }
    
    public function init() {
        // Initialize workspace on first load
        $this->ensure_workspace_exists();
    }
    
    public function activate() {
        // Create workspace when plugin is activated
        $this->create_workspace();
    }
    
    public function deactivate() {
        // Clean up if needed
    }
    
    private function get_domain() {
        return parse_url(home_url(), PHP_URL_HOST);
    }
    
    private function get_api_base_url() {
        return get_option('ai_chatbot_api_url', 'https://chat-bot.pbsdigitals.com');
    }
    
    private function ensure_workspace_exists() {
        $workspace_created = get_option('ai_chatbot_workspace_created', false);
        if (!$workspace_created) {
            $this->create_workspace();
        }
    }
    
    private function create_workspace() {
        $api_url = $this->get_api_base_url() . '/workspace/';
        $domain = $this->get_domain();
        $site_title = get_bloginfo('name');
        $admin_email = get_option('admin_email');
        
        $response = wp_remote_post($api_url, array(
            'method' => 'POST',
            'headers' => array(
                'Content-Type' => 'application/json',
            ),
            'body' => json_encode(array(
                'domain' => $domain,
                'site_title' => $site_title,
                'admin_email' => $admin_email
            )),
            'timeout' => 30
        ));
        
        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) == 200) {
            $body = json_decode(wp_remote_retrieve_body($response), true);
            update_option('ai_chatbot_workspace_id', $body['workspace_id']);
            update_option('ai_chatbot_workspace_created', true);
        }
    }
    
    public function enqueue_scripts() {
        if (!$this->should_show_chatbot()) {
            return;
        }
        
        wp_enqueue_script(
            'ai-chatbot-frontend',
            AI_CHATBOT_PLUGIN_URL . 'assets/chatbot.js',
            array('jquery'),
            AI_CHATBOT_VERSION,
            true
        );
        
        wp_enqueue_style(
            'ai-chatbot-frontend',
            AI_CHATBOT_PLUGIN_URL . 'assets/chatbot.css',
            array(),
            AI_CHATBOT_VERSION
        );
        
        // Localize script with AJAX URL and nonce
        wp_localize_script('ai-chatbot-frontend', 'aiChatbot', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('ai_chatbot_nonce'),
            'domain' => $this->get_domain(),
            'api_url' => $this->get_api_base_url()
        ));
    }
    
    public function enqueue_admin_scripts($hook) {
        if ($hook !== 'settings_page_ai-chatbot-settings') {
            return;
        }
        
        wp_enqueue_script(
            'ai-chatbot-admin',
            AI_CHATBOT_PLUGIN_URL . 'assets/admin.js',
            array('jquery'),
            AI_CHATBOT_VERSION,
            true
        );
        
        wp_enqueue_style(
            'ai-chatbot-admin',
            AI_CHATBOT_PLUGIN_URL . 'assets/admin.css',
            array(),
            AI_CHATBOT_VERSION
        );
        
        wp_localize_script('ai-chatbot-admin', 'aiChatbotAdmin', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('ai_chatbot_admin_nonce'),
            'domain' => $this->get_domain(),
            'api_url' => $this->get_api_base_url()
        ));
    }
    
    private function should_show_chatbot() {
        $show_on_all = get_option('ai_chatbot_show_on_all', true);
        $enabled = get_option('ai_chatbot_enabled', false);
        
        if (!$enabled || is_admin()) {
            return false;
        }
        
        if ($show_on_all) {
            return true;
        }
        
        // Add logic for specific pages if needed
        return false;
    }
    
    public function add_chatbot_html() {
        if (!$this->should_show_chatbot()) {
            return;
        }
        
        $bubble_color = get_option('ai_chatbot_bubble_color', '#007cba');
        $chat_title = get_option('ai_chatbot_title', 'Ask me anything!');
        $placeholder = get_option('ai_chatbot_placeholder', 'Type your question here...');
        
        ?>
        <div id="ai-chatbot-container" style="display: none;">
            <!-- Chat Bubble -->
            <div id="ai-chatbot-bubble" style="background-color: <?php echo esc_attr($bubble_color); ?>">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none">
                    <path d="M12 2C6.48 2 2 6.48 2 12c0 1.54.36 3.04 1.05 4.35L1 22l5.65-2.05C8.96 21.64 10.46 22 12 22c5.52 0 10-4.48 10-10S17.52 2 12 2zm0 18c-1.4 0-2.76-.35-3.95-1.05L3 20l1.05-5.05C3.35 13.76 3 12.4 3 11c0-4.96 4.04-9 9-9s9 4.04 9 9-4.04 9-9 9z" fill="white"/>
                </svg>
            </div>
            
            <!-- Chat Window -->
            <div id="ai-chatbot-window" style="display: none;">
                <div id="ai-chatbot-header">
                    <h4><?php echo esc_html($chat_title); ?></h4>
                    <button id="ai-chatbot-close">&times;</button>
                </div>
                
                <div id="ai-chatbot-messages"></div>
                
                <div id="ai-chatbot-input-container">
                    <input type="text" id="ai-chatbot-input" placeholder="<?php echo esc_attr($placeholder); ?>" />
                    <button id="ai-chatbot-send">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                            <path d="M2 21l21-9L2 3v7l15 2-15 2v7z" fill="currentColor"/>
                        </svg>
                    </button>
                </div>
                
                <div id="ai-chatbot-loading" style="display: none;">
                    <div class="ai-chatbot-typing">
                        <span></span><span></span><span></span>
                    </div>
                    <span>Thinking...</span>
                </div>
            </div>
        </div>
        <?php
    }
    
    public function handle_chat_request() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'ai_chatbot_nonce')) {
            wp_die('Security check failed');
        }
        
        $question = sanitize_text_field($_POST['question']);
        $session_id = sanitize_text_field($_POST['session_id']);
        
        if (empty($question)) {
            wp_send_json_error('Question is required');
        }
        
        // Make API request to Django backend
        $api_url = $this->get_api_base_url() . '/chat/';
        $domain = $this->get_domain();
        
        $response = wp_remote_post($api_url, array(
            'method' => 'POST',
            'headers' => array(
                'Content-Type' => 'application/json',
            ),
            'body' => json_encode(array(
                'domain' => $domain,
                'question' => $question,
                'session_id' => $session_id
            )),
            'timeout' => 60
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error('Failed to get response from AI service');
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        if ($response_code === 200) {
            wp_send_json_success($body);
        } else {
            wp_send_json_error($body['error'] ?? 'Unknown error occurred');
        }
    }
    
    // Admin functionality
    public function add_admin_menu() {
        add_options_page(
            'AI Chatbot Settings',
            'AI Chatbot',
            'manage_options',
            'ai-chatbot-settings',
            array($this, 'admin_page')
        );
    }
    
    public function admin_init() {
        // Register settings
        register_setting('ai_chatbot_settings', 'ai_chatbot_enabled');
        register_setting('ai_chatbot_settings', 'ai_chatbot_api_url');
        register_setting('ai_chatbot_settings', 'ai_chatbot_title');
        register_setting('ai_chatbot_settings', 'ai_chatbot_placeholder');
        register_setting('ai_chatbot_settings', 'ai_chatbot_bubble_color');
        register_setting('ai_chatbot_settings', 'ai_chatbot_show_on_all');
    }
    
    public function admin_page() {
        $workspace_status = $this->get_workspace_status();
        ?>
        <div class="wrap">
            <h1>AI Chatbot Settings</h1>
            
            <div class="ai-chatbot-admin-container">
                <!-- Status Section -->
                <div class="ai-chatbot-status-card">
                    <h2>Workspace Status</h2>
                    <div class="workspace-info">
                        <p><strong>Domain:</strong> <?php echo esc_html($this->get_domain()); ?></p>
                        <?php if ($workspace_status && $workspace_status['exists']): ?>
                            <p><strong>Status:</strong> <span class="status-active">Active</span></p>
                            <p><strong>Documents:</strong> <?php echo intval($workspace_status['documents_count']); ?></p>
                            <p><strong>Total Chunks:</strong> <?php echo intval($workspace_status['total_chunks']); ?></p>
                        <?php else: ?>
                            <p><strong>Status:</strong> <span class="status-inactive">Not initialized</span></p>
                            <button id="initialize-workspace" class="button button-primary">Initialize Workspace</button>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Document Upload Section -->
                <div class="ai-chatbot-upload-card">
                    <h2>Upload Documents</h2>
                    <p>Upload PDF, DOCX, TXT, or CSV files to train your chatbot:</p>
                    
                    <div id="document-upload-area">
                        <input type="file" id="document-files" multiple accept=".pdf,.docx,.txt,.csv" />
                        <button id="upload-documents" class="button button-primary">Upload Documents</button>
                    </div>
                    
                    <div id="upload-progress" style="display: none;">
                        <progress id="upload-progress-bar" max="100" value="0"></progress>
                        <span id="upload-status">Uploading...</span>
                    </div>
                    
                    <div id="upload-results"></div>
                </div>
                
                <!-- Documents List -->
                <?php if ($workspace_status && !empty($workspace_status['documents'])): ?>
                <div class="ai-chatbot-documents-card">
                    <h2>Uploaded Documents</h2>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th>Filename</th>
                                <th>Type</th>
                                <th>Chunks</th>
                                <th>Uploaded</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($workspace_status['documents'] as $doc): ?>
                            <tr>
                                <td><?php echo esc_html($doc['filename']); ?></td>
                                <td><?php echo esc_html(strtoupper($doc['file_type'])); ?></td>
                                <td><?php echo intval($doc['chunks_count']); ?></td>
                                <td><?php echo esc_html(date('Y-m-d H:i', strtotime($doc['uploaded_at']))); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
                
                <!-- Settings Form -->
                <form method="post" action="options.php" class="ai-chatbot-settings-form">
                    <?php settings_fields('ai_chatbot_settings'); ?>
                    
                    <h2>Chatbot Configuration</h2>
                    
                    <table class="form-table">
                        <tr>
                            <th scope="row">Enable Chatbot</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="ai_chatbot_enabled" value="1" <?php checked(get_option('ai_chatbot_enabled'), 1); ?> />
                                    Show chatbot on website
                                </label>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">API Server URL</th>
                            <td>
                                <input type="url" name="ai_chatbot_api_url" value="<?php echo esc_attr(get_option('ai_chatbot_api_url', 'http://your-vps-domain.com/api')); ?>" class="regular-text" />
                                <p class="description">URL of your AI chatbot backend service</p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">Chat Title</th>
                            <td>
                                <input type="text" name="ai_chatbot_title" value="<?php echo esc_attr(get_option('ai_chatbot_title', 'Ask me anything!')); ?>" class="regular-text" />
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">Input Placeholder</th>
                            <td>
                                <input type="text" name="ai_chatbot_placeholder" value="<?php echo esc_attr(get_option('ai_chatbot_placeholder', 'Type your question here...')); ?>" class="regular-text" />
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">Bubble Color</th>
                            <td>
                                <input type="color" name="ai_chatbot_bubble_color" value="<?php echo esc_attr(get_option('ai_chatbot_bubble_color', '#007cba')); ?>" />
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">Show on All Pages</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="ai_chatbot_show_on_all" value="1" <?php checked(get_option('ai_chatbot_show_on_all'), 1); ?> />
                                    Display chatbot on all pages
                                </label>
                            </td>
                        </tr>
                    </table>
                    
                    <?php submit_button(); ?>
                </form>
            </div>
        </div>
        <?php
    }
    
    public function handle_document_upload() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'ai_chatbot_admin_nonce')) {
            wp_die('Security check failed');
        }
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        
        if (empty($_FILES['files'])) {
            wp_send_json_error('No files uploaded');
        }
        
        // Prepare files for API
        $files = array();
        $file_data = $_FILES['files'];
        
        // Handle multiple files
        if (is_array($file_data['name'])) {
            for ($i = 0; $i < count($file_data['name']); $i++) {
                if ($file_data['error'][$i] === UPLOAD_ERR_OK) {
                    $files[] = array(
                        'name' => $file_data['name'][$i],
                        'type' => $file_data['type'][$i],
                        'tmp_name' => $file_data['tmp_name'][$i],
                        'size' => $file_data['size'][$i]
                    );
                }
            }
        } else {
            if ($file_data['error'] === UPLOAD_ERR_OK) {
                $files[] = array(
                    'name' => $file_data['name'],
                    'type' => $file_data['type'],
                    'tmp_name' => $file_data['tmp_name'],
                    'size' => $file_data['size']
                );
            }
        }
        
        if (empty($files)) {
            wp_send_json_error('No valid files found');
        }
        
        // Send to Django API
        $api_url = $this->get_api_base_url() . '/upload/';
        $domain = $this->get_domain();
        
        // Prepare multipart data
        $boundary = wp_generate_uuid4();
        $post_data = '';
        
        // Add domain field
        $post_data .= "--$boundary\r\n";
        $post_data .= "Content-Disposition: form-data; name=\"domain\"\r\n\r\n";
        $post_data .= $domain . "\r\n";
        
        // Add files
        foreach ($files as $file) {
            $post_data .= "--$boundary\r\n";
            $post_data .= "Content-Disposition: form-data; name=\"files\"; filename=\"{$file['name']}\"\r\n";
            $post_data .= "Content-Type: {$file['type']}\r\n\r\n";
            $post_data .= file_get_contents($file['tmp_name']) . "\r\n";
        }
        
        $post_data .= "--$boundary--\r\n";
        
        $response = wp_remote_post($api_url, array(
            'method' => 'POST',
            'headers' => array(
                'Content-Type' => "multipart/form-data; boundary=$boundary",
                'Content-Length' => strlen($post_data)
            ),
            'body' => $post_data,
            'timeout' => 120
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error('Upload failed: ' . $response->get_error_message());
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        if ($response_code === 200) {
            wp_send_json_success($body);
        } else {
            wp_send_json_error($body['error'] ?? 'Upload failed');
        }
    }
    
    private function get_workspace_status() {
        $api_url = $this->get_api_base_url() . '/workspace/status/?domain=' . urlencode($this->get_domain());
        
        $response = wp_remote_get($api_url, array(
            'timeout' => 30
        ));
        
        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) == 200) {
            return json_decode(wp_remote_retrieve_body($response), true);
        }
        
        return null;
    }
}

// Initialize the plugin
new AIChatbotPlugin();