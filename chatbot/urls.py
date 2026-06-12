from django.urls import path
from . import views

urlpatterns = [
    path('health/', views.health_check, name='health_check'),
    path('workspace/', views.WorkspaceAPIView.as_view(), name='workspace'),
    path('workspace/status/', views.WorkspaceStatusAPIView.as_view(), name='workspace_status'),
    path('upload/', views.DocumentUploadAPIView.as_view(), name='upload_documents'),
    path('chat/', views.ChatAPIView.as_view(), name='chat'),
]