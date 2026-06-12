from django.db import models
import uuid
from django.utils import timezone

class Workspace(models.Model):
    """
    Each WordPress site gets its own workspace based on domain name
    """
    domain = models.CharField(max_length=255, unique=True, db_index=True)
    workspace_id = models.CharField(max_length=50, unique=True, default=uuid.uuid4)
    created_at = models.DateTimeField(default=timezone.now)
    updated_at = models.DateTimeField(auto_now=True)
    is_active = models.BooleanField(default=True)
    
    # Optional metadata
    site_title = models.CharField(max_length=255, blank=True)
    admin_email = models.EmailField(blank=True)
    groq_api_key = models.CharField(max_length=200, blank=True)
    
    class Meta:
        db_table = 'workspaces'
        
    def __str__(self):
        return f"Workspace: {self.domain}"
    
    @classmethod
    def get_or_create_workspace(cls, domain):
        """Get or create workspace for a domain"""
        domain = domain.lower().strip()
        workspace, created = cls.objects.get_or_create(
            domain=domain,
            defaults={'workspace_id': f"ws_{uuid.uuid4().hex[:10]}"}
        )
        return workspace

class Document(models.Model):
    """
    Documents uploaded to workspaces
    """
    workspace = models.ForeignKey(Workspace, on_delete=models.CASCADE, related_name='documents')
    filename = models.CharField(max_length=255)
    file_path = models.CharField(max_length=500)
    file_size = models.IntegerField()
    file_type = models.CharField(max_length=10)  # pdf, docx, txt, csv
    chunks_count = models.IntegerField(default=0)
    uploaded_at = models.DateTimeField(default=timezone.now)
    processed = models.BooleanField(default=False)
    
    class Meta:
        db_table = 'documents'
        
    def __str__(self):
        return f"{self.filename} - {self.workspace.domain}"

class ChatSession(models.Model):
    """
    Optional: Track chat sessions for analytics
    """
    workspace = models.ForeignKey(Workspace, on_delete=models.CASCADE, related_name='chat_sessions')
    session_id = models.CharField(max_length=100, db_index=True)
    user_ip = models.GenericIPAddressField(blank=True, null=True)
    user_agent = models.TextField(blank=True)
    created_at = models.DateTimeField(default=timezone.now)
    last_activity = models.DateTimeField(auto_now=True)
    
    class Meta:
        db_table = 'chat_sessions'

class ChatMessage(models.Model):
    """
    Optional: Store chat history for analytics
    """
    session = models.ForeignKey(ChatSession, on_delete=models.CASCADE, related_name='messages')
    role = models.CharField(max_length=10, choices=[('user', 'User'), ('assistant', 'Assistant')])
    content = models.TextField()
    timestamp = models.DateTimeField(default=timezone.now)
    
    class Meta:
        db_table = 'chat_messages'
        ordering = ['timestamp']