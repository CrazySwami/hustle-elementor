jQuery(window).on('elementor:init', function() {
    const buttonHTML = `<div id="hustle-fab-container" style="position:fixed;bottom:80px;left:10px;z-index:999999;display:flex;align-items:center;"><div id="hustle-fab-btn" style="width:45px;height:45px;background:linear-gradient(135deg, #667eea 0%, #764ba2 100%);border-radius:50%;cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:22px;color:white;box-shadow:0 4px 15px rgba(0,0,0,0.3);">🐼</div></div>`;
    
    const modalHTML = `
        <div id="hustle-modal-overlay" style="position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.6);z-index:1000000;display:none;align-items:center;justify-content:center;">
            <div style="background:white;width:450px;border-radius:12px;overflow:hidden;font-family:sans-serif;box-shadow:0 20px 50px rgba(0,0,0,0.2);">
                <div style="background:#f7f9fc;padding:15px 20px;border-bottom:1px solid #eee;display:flex;justify-content:space-between;">
                    <h2 style="margin:0;font-size:18px;">🐼 AI Widget Architect</h2><button id="hustle-close-btn" style="background:none;border:none;font-size:24px;cursor:pointer;">&times;</button>
                </div>
                <div style="padding:20px;">
                    <textarea id="hustle-prompt-input" style="width:100%;height:120px;padding:10px;border:1px solid #ddd;border-radius:8px;font-size:14px;margin-bottom:15px;" placeholder="Describe your widget..."></textarea>
                    <div style="display:flex;justify-content:space-between;align-items:center;">
                        <button id="hustle-submit-btn" style="background:#764ba2;color:white;border:none;padding:10px 25px;border-radius:6px;cursor:pointer;font-weight:bold;">Generate Widget</button>
                        <div id="hustle-console" style="font-size:12px;color:#666;font-family:monospace;display:none;">Ready.</div>
                    </div>
                </div>
            </div>
        </div>`;

    jQuery('body').append(buttonHTML + modalHTML);

    jQuery('#hustle-fab-btn').on('click', function() { jQuery('#hustle-modal-overlay').css('display', 'flex'); });
    jQuery('#hustle-close-btn').on('click', function() { jQuery('#hustle-modal-overlay').hide(); });

    jQuery('#hustle-submit-btn').on('click', function() {
        var prompt = jQuery('#hustle-prompt-input').val();
        if(!prompt) return;
        
        var $btn = jQuery(this);
        var $console = jQuery('#hustle-console');
        
        $btn.prop('disabled', true).css('opacity', 0.5);
        $console.show().text('🚀 Connecting to AI...');

        jQuery.post(ajaxurl, { action: 'hustle_generate_widget', prompt: prompt }, function(res) {
            if (res.success) {
                $console.text('✅ Success! Check Console Logs.');
                // VERBOSE DEBUGGING
                console.group("🐼 HUSTLE AI DEBUG LOG");
                console.log("Provider:", res.data.debug.provider);
                console.log("Raw AI Output:", res.data.debug.full_raw_response);
                console.log("Parsed JSON:", res.data.debug.parsed_json);
                console.groupEnd();
                
                setTimeout(function() { location.reload(); }, 1500);
            } else {
                alert('Error: ' + res.data.message);
                console.error("Hustle Generation Error:", res.data);
                $btn.prop('disabled', false).css('opacity', 1);
                $console.hide();
            }
        });
    });
});