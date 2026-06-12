// Frontend chatbot JavaScript
jQuery(document).ready(function($) {
    let chatSession = generateSessionId();
    let isOpen = false;
    let messages = [];
    
    // Initialize chatbot
    initChatbot();
    
    function initChatbot() {
        // Show chatbot container
        $('#ai-chatbot-container').show();
        
        // Bind events
        $('#ai-chatbot-bubble').on('click', toggleChat);
        $('#ai-chatbot-close').on('click', closeChat);
        $('#ai-chatbot-send').on('click', sendMessage);
        $('#ai-chatbot-input').on('keypress', function(e) {
            if (e.which === 13) {
                sendMessage();
            }
        });
        
        // Add welcome message
        addMessage('assistant', 'Hello! I\'m here to help you with any questions about this website. What would you like to know?');
    }
    
    function toggleChat() {
        if (isOpen) {
            closeChat();
        } else {
            openChat();
        }
    }
    
    function openChat() {
        $('#ai-chatbot-window').slideDown(300);
        $('#ai-chatbot-bubble').addClass('chatbot-open');
        $('#ai-chatbot-input').focus();
        isOpen = true;
    }
    
    function closeChat() {
        $('#ai-chatbot-window').slideUp(300);
        $('#ai-chatbot-bubble').removeClass('chatbot-open');
        isOpen = false;
    }
    
    function sendMessage() {
        const input = $('#ai-chatbot-input');
        const question = input.val().trim();
        
        if (!question) {
            return;
        }
        
        // Clear input
        input.val('');
        
        // Add user message
        addMessage('user', question);
        
        // Show loading
        showLoading(true);
        
        // Send to backend
        $.ajax({
            url: aiChatbot.ajax_url,
            method: 'POST',
            data: {
                action: 'chatbot_query',
                nonce: aiChatbot.nonce,
                question: question,
                session_id: chatSession
            },
            success: function(response) {
                showLoading(false);
                
                if (response.success) {
                    addMessage('assistant', response.data.answer, response.data.sources);
                } else {
                    addMessage('assistant', 'Sorry, I encountered an error: ' + (response.data || 'Unknown error'));
                }
            },
            error: function() {
                showLoading(false);
                addMessage('assistant', 'Sorry, I\'m having trouble connecting to the AI service. Please try again later.');
            }
        });
    }
    
    function addMessage(role, content, sources = null) {
        const messagesContainer = $('#ai-chatbot-messages');
        const messageId = 'msg-' + Date.now();
        
        let sourceHtml = '';
        if (sources && sources.length > 0) {
            sourceHtml = '<div class="message-sources"><small><strong>Sources:</strong> ' + 
                        sources.join(', ') + '</small></div>';
        }
        
        const messageHtml = `
            <div class="chatbot-message ${role}-message" id="${messageId}">
                <div class="message-content">${content}</div>
                ${sourceHtml}
            </div>
        `;
        
        messagesContainer.append(messageHtml);
        scrollToBottom();
        
        // Store message
        messages.push({
            role: role,
            content: content,
            sources: sources,
            timestamp: new Date()
        });
    }
    
    function showLoading(show) {
        if (show) {
            $('#ai-chatbot-loading').show();
            scrollToBottom();
        } else {
            $('#ai-chatbot-loading').hide();
        }
    }
    
    function scrollToBottom() {
        const messagesContainer = $('#ai-chatbot-messages');
        messagesContainer.scrollTop(messagesContainer[0].scrollHeight);
    }
    
    function generateSessionId() {
        return 'sess-' + Math.random().toString(36).substr(2, 9) + '-' + Date.now();
    }
    
    // Auto-resize chat window on mobile
    function adjustChatSize() {
        const windowHeight = $(window).height();
        const chatWindow = $('#ai-chatbot-window');
        
        if (window.innerWidth <= 768) {
            chatWindow.css({
                'height': (windowHeight - 100) + 'px',
                'width': '100%',
                'right': '0',
                'bottom': '0'
            });
        } else {
            chatWindow.css({
                'height': '500px',
                'width': '350px',
                'right': '20px',
                'bottom': '80px'
            });
        }
    }
    
    // Handle window resize
    $(window).on('resize', adjustChatSize);
    adjustChatSize();
    
    // Handle outside clicks to close chat
    $(document).on('click', function(e) {
        if (isOpen && !$(e.target).closest('#ai-chatbot-container').length) {
            // Don't close immediately, add a small delay to prevent accidental closes
            setTimeout(function() {
                if (!$('#ai-chatbot-input').is(':focus')) {
                    // closeChat();
                }
            }, 100);
        }
    });
    
    // Prevent chat from closing when clicking inside
    $('#ai-chatbot-window').on('click', function(e) {
        e.stopPropagation();
    });
    
    // Add typing indicator animation
    function addTypingIndicator() {
        const typingHtml = `
            <div class="chatbot-message assistant-message typing-indicator" id="typing-indicator">
                <div class="message-content">
                    <div class="typing-dots">
                        <span></span>
                        <span></span>
                        <span></span>
                    </div>
                </div>
            </div>
        `;
        
        $('#ai-chatbot-messages').append(typingHtml);
        scrollToBottom();
    }
    
    function removeTypingIndicator() {
        $('#typing-indicator').remove();
    }
    
    // Enhanced message sending with typing indicator
    function sendMessageWithTyping() {
        const input = $('#ai-chatbot-input');
        const question = input.val().trim();
        
        if (!question) {
            return;
        }
        
        input.val('');
        addMessage('user', question);
        addTypingIndicator();
        
        $.ajax({
            url: aiChatbot.ajax_url,
            method: 'POST',
            data: {
                action: 'chatbot_query',
                nonce: aiChatbot.nonce,
                question: question,
                session_id: chatSession
            },
            success: function(response) {
                removeTypingIndicator();
                
                if (response.success) {
                    addMessage('assistant', response.data.answer, response.data.sources);
                } else {
                    addMessage('assistant', 'Sorry, I encountered an error: ' + (response.data || 'Unknown error'));
                }
            },
            error: function() {
                removeTypingIndicator();
                addMessage('assistant', 'Sorry, I\'m having trouble connecting right now. Please try again later.');
            }
        });
    }
    
    // Update send button click handler
    $('#ai-chatbot-send').off('click').on('click', sendMessageWithTyping);
    
    // Update enter key handler
    $('#ai-chatbot-input').off('keypress').on('keypress', function(e) {
        if (e.which === 13) {
            sendMessageWithTyping();
        }
    });
});