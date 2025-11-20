<?php
/**
 * Plugin Name: My Hustle Widget Generator
 * Description: AI-Powered Dynamic Widget Factory. (V18: Verbose Debug Logs added to Console).
 * Version: 18.0.0
 * Author: Hustle Inc
 */

if ( ! defined( 'ABSPATH' ) ) exit;

register_activation_hook( __FILE__, [ 'Hustle_Widget_Generator', 'install_defaults' ] );

class Hustle_Widget_Generator {

    private static $instance = null;

    public static function get_instance() {
        if ( ! self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'register_admin_page' ] );
        add_action( 'admin_init', [ $this, 'register_settings' ] );
        add_action( 'wp_ajax_hustle_generate_widget', [ $this, 'handle_ajax_generation' ] );
        add_action( 'init', [ $this, 'register_post_type' ] );
        add_action( 'elementor/widgets/register', [ $this, 'register_elementor_widgets' ] );
        add_action( 'elementor/editor/after_enqueue_scripts', [ $this, 'enqueue_editor_scripts' ] );
        add_action( 'admin_head', [ $this, 'inject_admin_styles' ] );
        add_shortcode( 'hustle_widget', [ $this, 'render_shortcode' ] );
    }

    public function render_shortcode( $atts ) {
        $atts = shortcode_atts( [ 'id' => 0 ], $atts, 'hustle_widget' );
        if ( ! $atts['id'] ) return '';
        $post = get_post( $atts['id'] );
        if ( ! $post || $post->post_type !== 'hustle_widget' ) return '';
        $data = json_decode( $post->post_content, true );
        if ( ! $data ) return '';

        $html = $data['html_template'] ?? $data['html'] ?? $data['code'] ?? '';
        $css  = $data['css'] ?? '';
        
        if ( isset( $data['controls'] ) && is_array($data['controls']) ) {
            foreach ( $data['controls'] as $control ) {
                $placeholder = '{{settings.' . $control['name'] . '}}';
                $val = $control['default'] ?? '';
                $html = str_replace( $placeholder, $val, $html );
            }
        }
        
        $html = preg_replace('/{{settings\..*?}}/', '', $html);
        $uid = 'hustle-' . $atts['id'];
        $css = str_replace( '{{WRAPPER}}', '.' . $uid, $css );

        return '<div class="' . $uid . '">' . '<style>' . $css . '</style>' . $html . '</div>';
    }

    public function handle_ajax_generation() {
        if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( 'Unauthorized' );
        
        $prompt = sanitize_text_field( $_POST['prompt'] );
        $selected_provider = get_option( 'hustle_selected_model', 'google' );

        // Create a temporary ID for the prompt context, though real ID comes after save
        $temp_id = '%%ID%%'; 

        $system_prompt = "You are an Expert Elementor Widget Developer. 
        Create a COMPLETE, VALID PHP class for a custom Elementor Widget.
        
        CRITICAL RULES - FOLLOW EXACTLY:
        1. Class Name MUST be: Hustle_Widget_{$temp_id}
        2. Extend: \Elementor\Widget_Base (MUST include backslash)
        3. ALL Elementor classes MUST use full namespace with backslash: \Elementor\Controls_Manager, \Elementor\Group_Control_Typography, etc.
        4. Methods required: get_name(), get_title(), get_icon(), get_categories(), register_controls(), render().
        5. get_name() must return 'hustle_widget_{$temp_id}'.
        6. get_categories() must return [ 'general' ].
        7. In register_controls(), use \Elementor\Controls_Manager::TEXT, ::COLOR, ::WYSIWYG, ::URL, ::REPEATER, etc.
        8. In render(), use proper PHP tags. Start with: protected function render() { \$settings = \$this->get_settings_for_display(); ?>
        9. When mixing PHP and HTML in render(), use <?php and ?> correctly.
        10. For loops in render(), use: <?php foreach (\$settings['items'] as \$item) : ?> ... <?php endforeach; ?>
        11. For echo statements: <?php echo esc_html(\$item['text']); ?>
        12. Do NOT close the final PHP tag.
        13. Return ONLY the class code, no explanations.
        
        CORRECT Example:
        class Hustle_Widget_{$temp_id} extends \Elementor\Widget_Base {
            public function get_name() { return 'hustle_widget_{$temp_id}'; }
            public function get_title() { return 'My Widget'; }
            public function get_icon() { return 'eicon-code'; }
            public function get_categories() { return [ 'general' ]; }
            
            protected function register_controls() {
                \$this->start_controls_section('content', ['label' => 'Content', 'tab' => \Elementor\Controls_Manager::TAB_CONTENT]);
                \$this->add_control('title', ['label' => 'Title', 'type' => \Elementor\Controls_Manager::TEXT, 'default' => 'Hello']);
                \$this->end_controls_section();
            }
            
            protected function render() {
                \$settings = \$this->get_settings_for_display();
                ?>
                <div class=\"my-widget\">
                    <h2><?php echo esc_html(\$settings['title']); ?></h2>
                </div>
                <?php
            }
        }
        ";

        $url = ''; $headers = []; $body = [];

        // 1. SETUP REQUEST (Same as before)
        if ( strpos($selected_provider, 'google') !== false || strpos($selected_provider, 'gemini') !== false ) {
            $api_key = get_option( 'hustle_gemini_key' );
            if(!$api_key) wp_send_json_error('Missing Gemini API Key');
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-3-pro-preview:generateContent?key=" . $api_key;
            $headers = [ 'Content-Type' => 'application/json' ];
            $body = [ 'contents' => [ [ 'role' => 'user', 'parts' => [ ['text' => $system_prompt . "\n\nRequest: " . $prompt] ] ] ] ];
        }
        elseif ( strpos($selected_provider, 'openai') !== false || strpos($selected_provider, 'gpt') !== false ) {
            $api_key = get_option( 'hustle_openai_key' );
            if(!$api_key) wp_send_json_error('Missing OpenAI API Key');
            $url = 'https://api.openai.com/v1/chat/completions';
            $headers = [ 'Authorization' => 'Bearer ' . $api_key, 'Content-Type' => 'application/json' ];
            $body = [ 'model' => 'gpt-5.1-thinking', 'messages' => [ ['role' => 'system', 'content' => $system_prompt], ['role' => 'user', 'content' => $prompt] ], 'temperature' => 0.7 ];
        }
        elseif ( strpos($selected_provider, 'anthropic') !== false || strpos($selected_provider, 'claude') !== false ) {
            $api_key = get_option( 'hustle_anthropic_key' );
            if(!$api_key) wp_send_json_error('Missing Anthropic API Key');
            $url = 'https://api.anthropic.com/v1/messages';
            $headers = [ 'x-api-key' => $api_key, 'anthropic-version' => '2023-06-01', 'content-type' => 'application/json' ];
            $body = [ 'model' => 'claude-4-5-sonnet-20251022', 'max_tokens' => 4000, 'system' => $system_prompt, 'messages' => [ ['role' => 'user', 'content' => $prompt] ] ];
        }

        if(!$url) wp_send_json_error("Provider Config Error. Resave settings.");

        // 2. EXECUTE
        $response = wp_remote_post( $url, [ 'headers' => $headers, 'body' => json_encode($body), 'timeout' => 120 ] );
        
        if ( is_wp_error( $response ) ) wp_send_json_error( 'Connection Error: ' . $response->get_error_message() );
        $raw_body = json_decode( wp_remote_retrieve_body( $response ), true );

        // 3. EXTRACT
        $content_str = '';
        if ( isset($raw_body['choices'][0]['message']['content']) ) $content_str = $raw_body['choices'][0]['message']['content'];
        elseif ( isset($raw_body['content'][0]['text']) ) $content_str = $raw_body['content'][0]['text'];
        elseif ( isset($raw_body['candidates'][0]['content']['parts'][0]['text']) ) $content_str = $raw_body['candidates'][0]['content']['parts'][0]['text'];
        else {
            wp_send_json_error([ 'message' => 'API Error: Structure unknown', 'debug_response' => $raw_body ]);
        }

        // 4. CLEAN PHP
        $clean_code = $content_str;
        // Remove Markdown wrapper
        if (preg_match('/```php\s*([\s\S]*?)\s*```/', $content_str, $matches)) $clean_code = $matches[1];
        elseif (preg_match('/```\s*([\s\S]*?)\s*```/', $content_str, $matches)) $clean_code = $matches[1];
        
        // Only remove the FIRST <?php tag if present at the very start
        $clean_code = preg_replace('/^<\?php\s*/', '', $clean_code);
        $clean_code = trim($clean_code);
        
        // 4.5 PRE-VALIDATION (Check for critical namespace errors)
        $validation_errors = [];
        
        // Check for missing backslashes in common Elementor classes
        if (strpos($clean_code, 'ElementorWidget_Base') !== false) {
            $validation_errors[] = "CRITICAL: Found 'ElementorWidget_Base' - should be '\\Elementor\\Widget_Base'";
        }
        
        if (strpos($clean_code, 'ElementorControls_Manager') !== false) {
            $validation_errors[] = "CRITICAL: Found 'ElementorControls_Manager' - should be '\\Elementor\\Controls_Manager'";
        }
        
        if (strpos($clean_code, 'ElementorRepeater') !== false) {
            $validation_errors[] = "CRITICAL: Found 'ElementorRepeater' - should be '\\Elementor\\Repeater'";
        }
        
        if (strpos($clean_code, 'ElementorGroup_Control') !== false) {
            $validation_errors[] = "CRITICAL: Found 'ElementorGroup_Control' - should be '\\Elementor\\Group_Control_...'";
        }
        
        // Reject if ANY errors found
        if (!empty($validation_errors)) {
            wp_send_json_error([
                'message' => 'AI Generated Invalid PHP Code - Please regenerate',
                'validation_errors' => $validation_errors,
                'raw_code' => $clean_code,
                'hint' => 'The AI did not follow the instructions. Try regenerating with a simpler prompt.'
            ]);
        }

        // 5. CREATE POST & SAVE FILE
        $post_id = wp_insert_post([
            'post_type' => 'hustle_widget',
            'post_title' => 'AI Widget - ' . substr($prompt, 0, 30),
            'post_status' => 'publish'
        ]);

        if(is_wp_error($post_id)) wp_send_json_error('Could not create post');

        // Replace Placeholder ID with Real ID
        $final_code = str_replace($temp_id, $post_id, $clean_code);
        
        // Extract Class Name for Metadata
        if(preg_match('/class\s+(\w+)\s+extends/', $final_code, $matches)) {
            $class_name = $matches[1];
            update_post_meta($post_id, '_hustle_class_name', $class_name);
            // Update Title
            wp_update_post(['ID' => $post_id, 'post_title' => $class_name]);
        } else {
            // Fallback if AI messed up class name
            $class_name = "Hustle_Widget_$post_id";
        }

        // Save to File
        $file_content = "<?php\nif ( ! defined( 'ABSPATH' ) ) exit;\n\n" . $final_code;
        $file_path = plugin_dir_path(__FILE__) . 'widgets/class-hustle-widget-' . $post_id . '.php';
        
        if(!file_put_contents($file_path, $file_content)) {
            wp_send_json_error("Failed to write to $file_path. Check permissions.");
        }

        // Save code to post content for backup/viewing
        wp_update_post(['ID' => $post_id, 'post_content' => $final_code]);

        // 7. RETURN SUCCESS
        wp_send_json_success([
            'name' => $class_name,
            'debug' => [
                'provider' => $selected_provider,
                'endpoint' => $url,
                'full_raw_response' => $content_str,
                'final_code' => $final_code,
                'parsed_json' => ['file' => $file_path, 'class' => $class_name]
            ]
        ]);
    }

    // ELEMENTOR REGISTRATION
    public function register_elementor_widgets( $widgets_manager ) {
        // Load all PHP files in widgets directory
        $files = glob( plugin_dir_path(__FILE__) . 'widgets/*.php' );
        foreach ( $files as $file ) {
            require_once $file;
            
            // Deduce Class Name from filename: class-hustle-widget-{ID}.php -> Hustle_Widget_{ID}
            if(preg_match('/class-hustle-widget-(\d+)\.php/', basename($file), $matches)) {
                $class_name = "Hustle_Widget_" . $matches[1];
                if ( class_exists( $class_name ) ) {
                    $widgets_manager->register( new $class_name() );
                }
            }
        }
    }

    public function render_settings_page() {
        $active_tab = isset( $_GET['tab'] ) ? $_GET['tab'] : 'settings';
        ?>
        <div class="hustle-wrapper">
            <div class="hustle-header"><h1><span>🐼</span> Hustle Widget AI</h1></div>
            <div class="hustle-tabs">
                <a href="?page=hustle-generator&tab=settings" class="hustle-tab <?php echo $active_tab == 'settings' ? 'active' : ''; ?>">Settings</a>
                <a href="?page=hustle-generator&tab=library" class="hustle-tab <?php echo $active_tab == 'library' ? 'active' : ''; ?>">Widget Library</a>
            </div>

            <?php if ( $active_tab == 'library' ) : ?>
                <div class="hustle-card-ui" style="background: linear-gradient(135deg, #fdfbfb 0%, #ebedee 100%); border: 1px solid #e2e8f0;">
                    <h2 style="margin-top:0;">✨ Generate New Widget</h2>
                    <textarea id="admin-prompt" class="hustle-input" rows="3" placeholder="Describe your widget..."></textarea>
                    <div style="display:flex; align-items:center; margin-top:10px;">
                        <button id="admin-gen-btn" class="hustle-btn-gen">Generate Widget</button>
                        <span id="admin-status" style="margin-left:15px; font-weight:600; color:#666; display:none;">Ready</span>
                    </div>
                </div>

                <div class="hustle-grid">
                    <?php
                    $widgets = get_posts([ 'post_type' => 'hustle_widget', 'numberposts' => -1, 'post_status' => 'publish' ]);
                    foreach($widgets as $widget):
                        $raw_code = $widget->post_content;
                        // Simple preview for the admin card
                        $preview_html = '<div style="display:flex;align-items:center;justify-content:center;height:100%;background:#f8f9fa;color:#aaa;font-weight:bold;">PHP WIDGET</div>';
                    ?>
                    <div class="hustle-widget-card">
                        <div style="padding:15px; border-bottom:1px solid #eee; font-weight:bold; display:flex; justify-content:space-between; align-items:center;">
                            <span><?php echo esc_html($widget->post_title); ?></span>
                            <button class="hustle-btn-view-json" data-code="<?php echo esc_attr($raw_code); ?>" style="background:#eee; border:none; cursor:pointer; padding:5px 10px; border-radius:4px; font-size:10px;">&lt;/&gt;</button>
                        </div>
                        <div class="hustle-preview">
                            <?php echo $preview_html; ?>
                        </div>
                        <div class="hustle-footer">
                           <div style="padding:10px; font-size:11px; color:#666;">Class: <?php echo get_post_meta($widget->ID, '_hustle_class_name', true); ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Code Inspector Modal -->
                <div id="hustle-code-modal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.8); z-index:99999; align-items:center; justify-content:center;">
                    <div style="background:#1e1e1e; width:80%; height:80%; border-radius:8px; overflow:hidden; display:flex; flex-direction:column; box-shadow:0 20px 50px rgba(0,0,0,0.5);">
                        <div style="background:#252526; padding:15px; border-bottom:1px solid #333; display:flex; justify-content:space-between; align-items:center; color:#fff;">
                            <h3 style="margin:0; font-family:monospace;">🤖 AI Code Inspector</h3>
                            <button onclick="document.getElementById('hustle-code-modal').style.display='none'" style="background:none; border:none; color:#fff; font-size:24px; cursor:pointer;">&times;</button>
                        </div>
                        <div style="flex:1; padding:0; overflow:auto;">
                            <textarea id="hustle-code-view" style="width:100%; height:100%; background:#1e1e1e; color:#d4d4d4; border:none; padding:20px; font-family:monospace; font-size:14px; line-height:1.5; resize:none;" readonly></textarea>
                        </div>
                    </div>
                </div>

                <script>
                jQuery(document).ready(function($) {
                    // View Code Button
                    $('.hustle-btn-view-json').click(function() {
                        var code = $(this).attr('data-code');
                        $('#hustle-code-view').val(code);
                        $('#hustle-code-modal').css('display', 'flex');
                    });

                    $('#admin-gen-btn').click(function() {
                        var prompt = $('#admin-prompt').val();
                        if(!prompt) return alert('Enter a prompt!');
                        var $btn = $(this);
                        $btn.prop('disabled', true).text('Generating...');
                        $('#admin-status').show().text('Thinking (this may take up to 2 mins)...');
                        
                        $.post(ajaxurl, { action: 'hustle_generate_widget', prompt: prompt }, function(res) {
                            // Always show the code modal with the result
                            $('#hustle-code-modal').css('display', 'flex');
                            
                            if(res.success) {
                                var debugOutput = "✅ GENERATION SUCCESS\n\n";
                                debugOutput += "Provider: " + res.data.debug.provider + "\n";
                                debugOutput += "Class: " + res.data.name + "\n\n";
                                debugOutput += "⬇️ FINAL PHP CODE (SAVED TO FILE) ⬇️\n";
                                debugOutput += res.data.debug.final_code;
                                
                                $('#hustle-code-view').val(debugOutput);
                                $('#admin-status').text('Success! Reloading...');
                                
                                setTimeout(function() { 
                                    if(confirm("Widget Generated! Reload page to see it in the library?")) {
                                        location.reload(); 
                                    }
                                }, 1000);
                                
                            } else {
                                var errorOutput = "❌ GENERATION FAILED\n\n";
                                errorOutput += "Message: " + (res.data.message || 'Unknown Error') + "\n\n";
                                
                                if(res.data.hint) {
                                    errorOutput += "💡 HINT: " + res.data.hint + "\n\n";
                                }
                                
                                if(res.data.validation_errors) {
                                    errorOutput += "⚠️ VALIDATION ERRORS:\n";
                                    res.data.validation_errors.forEach(function(err) {
                                        errorOutput += "  • " + err + "\n";
                                    });
                                    errorOutput += "\n";
                                }
                                
                                if(res.data.raw_code) {
                                    errorOutput += "⬇️ GENERATED CODE (WITH ERRORS) ⬇️\n";
                                    errorOutput += res.data.raw_code + "\n";
                                }
                                
                                if(res.data.debug_response) {
                                    errorOutput += "\n⬇️ API DEBUG RESPONSE ⬇️\n";
                                    errorOutput += JSON.stringify(res.data.debug_response, null, 4) + "\n";
                                }
                                
                                $('#hustle-code-view').val(errorOutput);
                                $btn.prop('disabled', false).text('Generate Widget'); 
                                $('#admin-status').text('Failed - Check Modal');
                            }
                        }).fail(function(xhr, status, error) {
                            $('#hustle-code-modal').css('display', 'flex');
                            $('#hustle-code-view').val("❌ AJAX SYSTEM ERROR\n\nStatus: " + status + "\nError: " + error + "\nResponse: " + xhr.responseText);
                            $btn.prop('disabled', false).text('Generate Widget');
                            $('#admin-status').text('System Error.');
                        });
                    });
                });
                </script>

            <?php else : ?>
                <div class="hustle-card-ui">
                    <form method="post" action="options.php">
                        <?php settings_fields( 'hustle_options' ); do_settings_sections( 'hustle_options' ); ?>
                        <div class="hustle-form-group">
                            <label style="font-weight:bold;">Select Model</label>
                            <select name="hustle_selected_model" class="hustle-input">
                                <option value="google" <?php selected(get_option('hustle_selected_model'), 'google'); ?>>Google - Gemini 3 Pro</option>
                                <option value="openai" <?php selected(get_option('hustle_selected_model'), 'openai'); ?>>OpenAI - GPT-5.1 Thinking</option>
                                <option value="anthropic" <?php selected(get_option('hustle_selected_model'), 'anthropic'); ?>>Anthropic - Claude 4.5 Sonnet</option>
                            </select>
                        </div>
                        <hr>
                        <div class="hustle-provider-group"><span class="hustle-provider-title">🔵 Google Gemini API Key</span><input type="password" name="hustle_gemini_key" class="hustle-input" value="<?php echo esc_attr( get_option('hustle_gemini_key') ); ?>" /></div>
                        <div class="hustle-provider-group"><span class="hustle-provider-title">🟢 OpenAI API Key</span><input type="password" name="hustle_openai_key" class="hustle-input" value="<?php echo esc_attr( get_option('hustle_openai_key') ); ?>" /></div>
                        <div class="hustle-provider-group"><span class="hustle-provider-title">🟠 Anthropic API Key</span><input type="password" name="hustle_anthropic_key" class="hustle-input" value="<?php echo esc_attr( get_option('hustle_anthropic_key') ); ?>" /></div>
                        <?php submit_button('Save Keys', 'primary hustle-btn-gen'); ?>
                    </form>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
    
    public function register_settings() {
        register_setting( 'hustle_options', 'hustle_openai_key' );
        register_setting( 'hustle_options', 'hustle_anthropic_key' );
        register_setting( 'hustle_options', 'hustle_gemini_key' );
        register_setting( 'hustle_options', 'hustle_selected_model' );
    }
    
    public function register_post_type() { register_post_type( 'hustle_widget', [ 'label' => 'AI Widgets', 'public' => false, 'show_ui' => true, 'supports' => [ 'title' ] ]); }
    public function register_admin_page() { add_menu_page( 'Hustle Gen', 'Hustle AI', 'manage_options', 'hustle-generator', [ $this, 'render_settings_page' ], 'dashicons-buddicons-replies', 2 ); }
    public function enqueue_editor_scripts() { wp_enqueue_script( 'hustle-editor-js', plugin_dir_url( __FILE__ ) . 'editor.js', [ 'jquery' ], '18.0.0', true ); }
    public static function install_defaults() {}
    public function inject_admin_styles() { 
        if ( isset( $_GET['page'] ) && $_GET['page'] === 'hustle-generator' ) { 
            echo '<style>body{background:#f0f2f5;font-family:sans-serif}.hustle-wrapper{max-width:1000px;margin:40px auto;padding:20px}.hustle-card-ui{background:#fff;padding:30px;border-radius:12px;box-shadow:0 4px 6px rgba(0,0,0,0.05)}.hustle-input{width:100%;padding:10px;border:1px solid #ccc;border-radius:5px;margin-top:5px}.hustle-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:20px;margin-top:30px}.hustle-widget-card{background:#fff;border:1px solid #eee;border-radius:8px;overflow:hidden}.hustle-preview{height:150px;overflow:hidden;zoom:0.7;border-bottom:1px solid #eee}.hustle-btn-gen{background:#5a67d8;color:#fff;padding:10px 20px;border:none;border-radius:5px;cursor:pointer}</style>'; 
        } 
    }
}
Hustle_Widget_Generator::get_instance();