<?php
if ( ! defined( 'ABSPATH' ) ) exit;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Text_Shadow;
use Elementor\Icons_Manager;

class Elementor_Universal_Widget extends Widget_Base {

    private $definition;

    public function __construct($data = [], $args = null, $definition = []) {
        $this->definition = $definition;
        parent::__construct($data, $args);
    }

    public function get_name() { return 'hustle_widget_' . $this->definition['id']; }
    public function get_title() { return $this->definition['name']; }
    public function get_icon() { return 'eicon-code'; }
    public function get_categories() { return [ 'general' ]; }
    public function get_keywords() { return [ 'hustle', 'ai', 'widget', $this->definition['name'] ]; }

    protected function register_controls() {
        $this->register_tab_controls('content');
        $this->register_tab_controls('style');
    }

    private function register_tab_controls($tab_name) {
        $tab_constant = ($tab_name === 'content') ? Controls_Manager::TAB_CONTENT : Controls_Manager::TAB_STYLE;
        
        $this->start_controls_section("{$tab_name}_section", [ 'label' => ucfirst($tab_name), 'tab' => $tab_constant ]);

        foreach ($this->definition['controls'] as $control) {
            if (($control['tab'] ?? 'content') !== $tab_name) continue;

            if ($control['type'] === 'START_TABS') { $this->start_controls_tabs($control['name']); continue; }
            if ($control['type'] === 'END_TABS') { $this->end_controls_tabs(); continue; }
            if ($control['type'] === 'START_TAB') { $this->start_controls_tab($control['name'], [ 'label' => $control['label'] ]); continue; }
            if ($control['type'] === 'END_TAB') { $this->end_controls_tab(); continue; }

            if ($control['type'] === 'REPEATER') {
                $repeater = new \Elementor\Repeater();
                foreach ($control['fields'] as $sub_field) {
                    $repeater->add_control($sub_field['name'], $this->get_control_args($sub_field));
                }
                $this->add_control($control['name'], [
                    'label' => $control['label'],
                    'type' => Controls_Manager::REPEATER,
                    'fields' => $repeater->get_controls(),
                    'default' => $control['default'] ?? [],
                    'title_field' => '{{{ ' . ($control['title_field'] ?? 'title') . ' }}}',
                ]);
            } else {
                $this->add_control($control['name'], $this->get_control_args($control));
            }
        }

        if (isset($this->definition['groups'])) {
            foreach ($this->definition['groups'] as $group) {
                if (($group['tab'] ?? 'content') !== $tab_name) continue;
                $this->add_group_control( $this->map_group_type($group['type']), [ 'name' => $group['name'], 'selector' => "{{WRAPPER}} " . $group['selector'] ] );
            }
        }
        $this->end_controls_section();
    }

    private function get_control_args($control) {
        $args = [
            'label' => $control['label'],
            'type' => $this->map_type($control['type']),
            'default' => $control['default'] ?? '',
            'dynamic' => [ 'active' => true ],
            'global' => [ 'active' => true ],
        ];
        if (in_array($control['type'], ['SELECT', 'CHOOSE', 'HtmlTag'])) $args['options'] = $control['options'] ?? [];
        if (isset($control['selector'])) $args['selectors'] = [ "{{WRAPPER}} {$control['selector']}" => "{$control['property']}: {{VALUE}};" ];
        return $args;
    }

    private function map_type($type) {
        switch($type) {
            case 'COLOR': return Controls_Manager::COLOR;
            case 'TEXTAREA': return Controls_Manager::TEXTAREA;
            case 'WYSIWYG': return Controls_Manager::WYSIWYG;
            case 'URL': return Controls_Manager::URL;
            case 'SLIDER': return Controls_Manager::SLIDER;
            case 'SWITCHER': return Controls_Manager::SWITCHER;
            case 'MEDIA': return Controls_Manager::MEDIA;
            case 'GALLERY': return Controls_Manager::GALLERY;
            case 'ICONS': return Controls_Manager::ICONS;
            case 'DIMENSIONS': return Controls_Manager::DIMENSIONS;
            case 'SELECT': return Controls_Manager::SELECT;
            case 'CHOOSE': return Controls_Manager::CHOOSE;
            case 'NUMBER': return Controls_Manager::NUMBER;
            case 'DATE_TIME': return Controls_Manager::DATE_TIME;
            case 'CODE': return Controls_Manager::CODE;
            case 'HOVER_ANIMATION': return Controls_Manager::HOVER_ANIMATION;
            default: return Controls_Manager::TEXT;
        }
    }

    private function map_group_type($type) {
        switch($type) {
            case 'typography': return Group_Control_Typography::get_type();
            case 'border': return Group_Control_Border::get_type();
            case 'background': return Group_Control_Background::get_type();
            case 'box_shadow': return Group_Control_Box_Shadow::get_type();
            case 'text_shadow': return Group_Control_Text_Shadow::get_type();
            default: return false;
        }
    }

    protected function render() {
        $settings = $this->get_settings_for_display();
        $html = $this->definition['html_template'];

        foreach ($this->definition['controls'] as $control) {
            $key = $control['name'];
            if (!isset($settings[$key])) continue;

            // Complex Types Handling
            if ($control['type'] === 'MEDIA') {
                $html = str_replace("{{settings.$key}}", $settings[$key]['url'], $html);
            } 
            elseif ($control['type'] === 'GALLERY') {
                // Loop through gallery images
                $gallery_html = '';
                foreach($settings[$key] as $image) {
                    $gallery_html .= '<img src="' . $image['url'] . '" class="hustle-gallery-img">';
                }
                $html = str_replace("{{settings.$key}}", $gallery_html, $html);
            }
            elseif ($control['type'] === 'ICONS') {
                ob_start(); Icons_Manager::render_icon($settings[$key], [ 'aria-hidden' => 'true' ]);
                $html = str_replace("{{settings.$key}}", ob_get_clean(), $html);
            }
            elseif (is_string($settings[$key]) || is_numeric($settings[$key])) {
                $html = str_replace("{{settings.$key}}", $settings[$key], $html);
            }
        }

        // Repeater Loop
        foreach ($this->definition['controls'] as $control) {
            if ($control['type'] === 'REPEATER') {
                $name = $control['name'];
                if (preg_match("/<repeater name=\"$name\">(.*?)<\/repeater>/s", $html, $matches)) {
                    $list_html = '';
                    if (!empty($settings[$name])) {
                        foreach ($settings[$name] as $item) {
                            $item_html = $matches[1];
                            foreach ($item as $k => $v) {
                                if (is_string($v)) $item_html = str_replace("{{$k}}", $v, $item_html);
                                // Handle Icons inside Repeaters
                                if (isset($control['fields'])) { // Check if this field is an icon
                                    foreach($control['fields'] as $f) {
                                        if($f['name'] == $k && $f['type'] == 'ICONS') {
                                             ob_start(); Icons_Manager::render_icon($v, [ 'aria-hidden' => 'true' ]);
                                             $item_html = str_replace("{{$k}}", ob_get_clean(), $item_html);
                                        }
                                    }
                                }
                            }
                            $list_html .= $item_html;
                        }
                    }
                    $html = str_replace($matches[0], $list_html, $html);
                }
            }
        }

        if (!empty($this->definition['css'])) {
            $css = $this->definition['css'];
            $css = str_replace('{{WRAPPER}}', '#elementor-widget-' . $this->get_id(), $css);
            echo '<style>' . $css . '</style>';
        }

        if ( empty( trim( $html ) ) ) {
            if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
                echo '<div style="padding: 20px; text-align: center; background: #f0f0f0; border: 1px dashed #ccc;">Widget Content is Empty</div>';
            }
        } else {
            echo $html;
        }
    }
}