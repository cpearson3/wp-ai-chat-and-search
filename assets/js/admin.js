jQuery(document).ready(function($) {
    // Handle AI provider change to update model options
    function updateModelOptions() {
        const $providerSelect = $('[data-provider-select="true"]');
        if ($providerSelect.length === 0) return;

        const selectedProvider = $providerSelect.val();
        const providerModels = $providerSelect.data('provider-models');

        if (!providerModels || !providerModels[selectedProvider]) return;

        const models = providerModels[selectedProvider].models || {};

        // Update both extraction and generative model selects
        $('[data-model-select="true"]').each(function() {
            const $modelSelect = $(this);
            const currentValue = $modelSelect.data('current-value') || $modelSelect.val();
            let selectedValue = models[currentValue] ? currentValue : Object.keys(models)[0];

            // Clear existing options
            $modelSelect.empty();

            // Add new options for the selected provider
            $.each(models, function(modelId, modelLabel) {
                $modelSelect.append($('<option>', {
                    value: modelId,
                    text: modelLabel,
                    selected: modelId === selectedValue
                }));
            });

            if (selectedValue) {
                $modelSelect.val(selectedValue);
                $modelSelect.data('current-value', selectedValue);
            }
        });
    }

    // Bind provider change event
    $(document).on('change', '[data-provider-select="true"]', updateModelOptions);
    $(document).on('change', '[data-model-select="true"]', function() {
        $(this).data('current-value', $(this).val());
    });

    // Initialize on page load
    updateModelOptions();

    // Handle conditional fields visibility
    function updateConditionalFields() {
        $('.wp-ai-search-conditional-field').each(function() {
            const $field = $(this);
            const dependsOn = $field.data('depends-on');
            const dependsValue = $field.data('depends-value');
            
            // Find the dependency input
            // Try ID first (standard settings API)
            let $dependency = $('#wp_ai_search_plugin_' + dependsOn);
            
            // If not found by ID, it might be a checkbox without that specific ID or handled differently
            if ($dependency.length === 0) {
                $dependency = $('[name="wp_ai_search_plugin_' + dependsOn + '"]');
            }
            
            if ($dependency.length > 0) {
                let currentValue;
                
                if ($dependency.is(':checkbox')) {
                    currentValue = $dependency.is(':checked') ? '1' : '0';
                } else {
                    currentValue = $dependency.val();
                }
                
                // Compare values (convert both to strings for loose comparison)
                $field.toggle(String(currentValue) === String(dependsValue));
            }
        });
    }

    // Update fields on load
    updateConditionalFields();
    
    // Bind change events to all potential dependencies
    // We bind to any input that matches the pattern wp_ai_search_plugin_*
    $('select[id^="wp_ai_search_plugin_"], input[id^="wp_ai_search_plugin_"]').on('change', updateConditionalFields);

    // Handle reveal button functionality
    $('.wp-ai-search-reveal-api-key').on('click', function() {
        var inputField = $(this).siblings('.wp-ai-search-api-key-field');
        var inputType = inputField.attr('type');
        var icon = $(this).find('.dashicons');
        
        if (inputType === 'password') {
            inputField.attr('type', 'text');
            icon.removeClass('dashicons-visibility').addClass('dashicons-hidden');
        } else {
            inputField.attr('type', 'password');
            icon.removeClass('dashicons-hidden').addClass('dashicons-visibility');
        }
    });
    
    // Generate random token
    $('.wp-ai-search-generate-token').on('click', function() {
        // Generate a random token (32 characters)
        const generateRandomToken = () => {
            const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
            let token = '';
            for (let i = 0; i < 32; i++) {
                token += chars.charAt(Math.floor(Math.random() * chars.length));
            }
            return token;
        };
        
        // Get the input field and update its value
        const inputField = $(this).siblings('.wp-ai-search-api-key-field');
        const newToken = generateRandomToken();
        inputField.val(newToken);
        
        // Briefly show the token
        const originalType = inputField.attr('type');
        inputField.attr('type', 'text');
        setTimeout(() => {
            inputField.attr('type', originalType);
        }, 3000);
        
        // Show success message
        const $message = $('<div class="notice notice-success is-dismissible"><p>New token generated successfully! Save settings to apply changes.</p></div>');
        $(this).closest('form').before($message);
        
        // Auto-dismiss the message after 5 seconds
        setTimeout(() => {
            $message.fadeOut(500, function() {
                $(this).remove();
            });
        }, 5000);
    });

    $('.wp-ai-search-view-system-prompt').on('click', function() {
        const target = $(this).data('wp-ai-search-modal-target');
        const $modal = $('#' + target);

        if ($modal.length) {
            $modal.removeAttr('hidden').addClass('is-open');
            $('body').addClass('wp-ai-search-admin-modal-open');
        }
    });

    $('[data-wp-ai-search-modal-close]').on('click', function() {
        const target = $(this).data('wp-ai-search-modal-close');
        const $modal = $('#' + target);

        if ($modal.length) {
            $modal.attr('hidden', true).removeClass('is-open');
            $('body').removeClass('wp-ai-search-admin-modal-open');
        }
    });

    $(document).on('keydown', function(e) {
        if (e.key === 'Escape') {
            $('.wp-ai-search-admin-modal.is-open').attr('hidden', true).removeClass('is-open');
            $('body').removeClass('wp-ai-search-admin-modal-open');
        }
    });
});
