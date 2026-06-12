// Admin panel JavaScript for AI Chatbot
jQuery(document).ready(function($) {
    
    // Initialize workspace button
    $('#initialize-workspace').on('click', function(e) {
        e.preventDefault();
        initializeWorkspace();
    });
    
    // Document upload functionality
    $('#upload-documents').on('click', function(e) {
        e.preventDefault();
        uploadDocuments();
    });
    
    // File input change handler
    $('#document-files').on('change', function() {
        const files = this.files;
        let totalSize = 0;
        let validFiles = 0;
        
        for (let i = 0; i < files.length; i++) {
            const file = files[i];
            const extension = file.name.split('.').pop().toLowerCase();
            
            if (['pdf', 'docx', 'txt', 'csv'].includes(extension)) {
                validFiles++;
                totalSize += file.size;
            }
        }
        
        if (validFiles > 0) {
            const sizeInMB = (totalSize / 1024 / 1024).toFixed(2);
            $('#upload-documents').text(`Upload ${validFiles} file(s) (${sizeInMB} MB)`);
            $('#upload-documents').prop('disabled', false);
        } else {
            $('#upload-documents').text('Upload Documents');
            $('#upload-documents').prop('disabled', true);
            showMessage('Please select valid files (PDF, DOCX, TXT, CSV)', 'error');
        }
    });
    
    function initializeWorkspace() {
        const $button = $('#initialize-workspace');
        $button.prop('disabled', true).text('Initializing...');
        
        $.ajax({
            url: aiChatbotAdmin.api_url + '/workspace/',
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            data: JSON.stringify({
                domain: aiChatbotAdmin.domain,
                site_title: $('input[name="blogname"]').val() || '',
                admin_email: $('input[name="admin_email"]').val() || ''
            }),
            success: function(response) {
                showMessage('Workspace initialized successfully!', 'success');
                setTimeout(function() {
                    location.reload();
                }, 1500);
            },
            error: function(xhr, status, error) {
                console.error('Workspace initialization failed:', error);
                showMessage('Failed to initialize workspace: ' + error, 'error');
                $button.prop('disabled', false).text('Initialize Workspace');
            }
        });
    }
    
    function uploadDocuments() {
        const fileInput = $('#document-files')[0];
        const files = fileInput.files;
        
        if (!files || files.length === 0) {
            showMessage('Please select files to upload', 'error');
            return;
        }
        
        // Validate files
        const validExtensions = ['pdf', 'docx', 'txt', 'csv'];
        const maxFileSize = 50 * 1024 * 1024; // 50MB per file
        const validFiles = [];
        
        for (let i = 0; i < files.length; i++) {
            const file = files[i];
            const extension = file.name.split('.').pop().toLowerCase();
            
            if (!validExtensions.includes(extension)) {
                showMessage(`Invalid file type: ${file.name}. Supported types: PDF, DOCX, TXT, CSV`, 'error');
                return;
            }
            
            if (file.size > maxFileSize) {
                showMessage(`File too large: ${file.name}. Maximum size: 50MB`, 'error');
                return;
            }
            
            validFiles.push(file);
        }
        
        if (validFiles.length === 0) {
            return;
        }
        
        // Show progress
        $('#upload-progress').show();
        $('#upload-documents').prop('disabled', true);
        updateProgress(0, 'Preparing files...');
        
        // Create FormData
        const formData = new FormData();
        formData.append('action', 'upload_documents');
        formData.append('nonce', aiChatbotAdmin.nonce);
        
        // Add files
        validFiles.forEach(function(file) {
            formData.append('files[]', file);
        });
        
        // Upload via AJAX
        $.ajax({
            url: aiChatbotAdmin.ajax_url,
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            xhr: function() {
                const xhr = new window.XMLHttpRequest();
                xhr.upload.addEventListener('progress', function(evt) {
                    if (evt.lengthComputable) {
                        const percentComplete = (evt.loaded / evt.total) * 100;
                        updateProgress(percentComplete, 'Uploading files...');
                    }
                }, false);
                return xhr;
            },
            success: function(response) {
                $('#upload-progress').hide();
                $('#upload-documents').prop('disabled', false);
                
                if (response.success) {
                    handleUploadSuccess(response.data);
                    // Clear file input
                    $('#document-files').val('');
                    $('#upload-documents').text('Upload Documents');
                } else {
                    showMessage('Upload failed: ' + (response.data || 'Unknown error'), 'error');
                }
            },
            error: function(xhr, status, error) {
                $('#upload-progress').hide();
                $('#upload-documents').prop('disabled', false);
                console.error('Upload failed:', error);
                
                let errorMessage = 'Upload failed: ';
                if (xhr.responseJSON && xhr.responseJSON.error) {
                    errorMessage += xhr.responseJSON.error;
                } else {
                    errorMessage += error;
                }
                showMessage(errorMessage, 'error');
            }
        });
    }
    
    function updateProgress(percent, status) {
        $('#upload-progress-bar').val(percent);
        $('#upload-status').text(status + ' (' + Math.round(percent) + '%)');
    }
    
    function handleUploadSuccess(data) {
        let successCount = 0;
        let errorCount = 0;
        let totalChunks = 0;
        
        const resultsHtml = data.results.map(function(result) {
            if (result.success) {
                successCount++;
                totalChunks += result.chunks_added || 0;
                return `<div class="upload-result success">
                    ✅ <strong>${result.filename}</strong>: ${result.chunks_added} chunks added
                </div>`;
            } else {
                errorCount++;
                return `<div class="upload-result error">
                    ❌ <strong>${result.filename}</strong>: ${result.error}
                </div>`;
            }
        }).join('');
        
        $('#upload-results').html(resultsHtml);
        
        if (successCount > 0) {
            showMessage(`Successfully uploaded ${successCount} file(s) with ${totalChunks} total chunks!`, 'success');
            
            // Reload page after a delay to show updated document list
            setTimeout(function() {
                location.reload();
            }, 2000);
        }
        
        if (errorCount > 0) {
            showMessage(`${errorCount} file(s) failed to upload. See details below.`, 'warning');
        }
    }
    
    function showMessage(message, type = 'info') {
        // Remove existing messages
        $('.ai-chatbot-admin-message').remove();
        
        const messageClass = type === 'error' ? 'notice-error' : 
                           type === 'warning' ? 'notice-warning' : 
                           type === 'success' ? 'notice-success' : 'notice-info';
        
        const messageHtml = `
            <div class="notice ${messageClass} is-dismissible ai-chatbot-admin-message">
                <p>${message}</p>
            </div>
        `;
        
        $('.ai-chatbot-admin-container').prepend(messageHtml);
        
        // Auto-dismiss success messages
        if (type === 'success') {
            setTimeout(function() {
                $('.ai-chatbot-admin-message').fadeOut();
            }, 5000);
        }
        
        // Scroll to top to show message
        $('html, body').animate({ scrollTop: 0 }, 300);
    }
    
    // Handle dismissible notices
    $(document).on('click', '.notice-dismiss', function() {
        $(this).closest('.notice').fadeOut();
    });
    
    // Real-time workspace status check
    function checkWorkspaceStatus() {
        $.ajax({
            url: aiChatbotAdmin.api_url + '/workspace/status/',
            method: 'GET',
            data: {
                domain: aiChatbotAdmin.domain
            },
            success: function(response) {
                updateWorkspaceStatus(response);
            },
            error: function() {
                console.log('Could not check workspace status');
            }
        });
    }
    
    function updateWorkspaceStatus(status) {
        if (status.exists) {
            $('.workspace-info').html(`
                <p><strong>Domain:</strong> ${aiChatbotAdmin.domain}</p>
                <p><strong>Status:</strong> <span class="status-active">Active</span></p>
                <p><strong>Documents:</strong> ${status.documents_count}</p>
                <p><strong>Total Chunks:</strong> ${status.total_chunks}</p>
            `);
        }
    }
    
    // Check status on page load
    if ($('.ai-chatbot-status-card').length > 0) {
        setTimeout(checkWorkspaceStatus, 1000);
    }
    
    // Drag and drop functionality for file upload
    const uploadArea = $('#document-upload-area');
    
    uploadArea.on('dragover', function(e) {
        e.preventDefault();
        $(this).addClass('drag-over');
    });
    
    uploadArea.on('dragleave', function(e) {
        e.preventDefault();
        $(this).removeClass('drag-over');
    });
    
    uploadArea.on('drop', function(e) {
        e.preventDefault();
        $(this).removeClass('drag-over');
        
        const files = e.originalEvent.dataTransfer.files;
        const fileInput = $('#document-files')[0];
        fileInput.files = files;
        
        // Trigger change event
        $(fileInput).trigger('change');
    });
    
    // Confirmation for bulk actions
    $('#bulk-delete-docs').on('click', function(e) {
        if (!confirm('Are you sure you want to delete selected documents? This action cannot be undone.')) {
            e.preventDefault();
        }
    });
    
    // Auto-save settings
    $('input[name^="ai_chatbot_"]').on('change', function() {
        const $this = $(this);
        const setting = $this.attr('name');
        const value = $this.is(':checkbox') ? ($this.is(':checked') ? 1 : 0) : $this.val();
        
        // Show saving indicator
        $this.after('<span class="saving-indicator">💾</span>');
        
        setTimeout(function() {
            $('.saving-indicator').remove();
        }, 1000);
    });
    
    // Preview chatbot bubble color
    $('input[name="ai_chatbot_bubble_color"]').on('input', function() {
        const color = $(this).val();
        $('#ai-chatbot-bubble-preview').css('background-color', color);
    });
    
    // Initialize color preview if exists
    if ($('#ai-chatbot-bubble-preview').length === 0 && $('input[name="ai_chatbot_bubble_color"]').length > 0) {
        const currentColor = $('input[name="ai_chatbot_bubble_color"]').val();
        $('input[name="ai_chatbot_bubble_color"]').after(
            `<span id="ai-chatbot-bubble-preview" style="display:inline-block;width:30px;height:30px;border-radius:50%;background-color:${currentColor};margin-left:10px;vertical-align:middle;"></span>`
        );
    }
});