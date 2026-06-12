from rest_framework.views import APIView
from rest_framework.response import Response
from rest_framework import status
from rest_framework.parsers import MultiPartParser, FormParser
from django.http import JsonResponse
from django.views.decorators.csrf import csrf_exempt
from django.utils.decorators import method_decorator
from django.core.files.storage import default_storage
import os
import uuid
from urllib.parse import urlparse

from .models import Workspace, Document, ChatSession, ChatMessage
from .services import FileProcessor, VectorStore, ChatService


class WorkspaceAPIView(APIView):
    """Handle workspace operations"""
    
    def post(self, request):
        """Create or get workspace for a domain"""
        domain = request.data.get('domain')
        site_title = request.data.get('site_title', '')
        admin_email = request.data.get('admin_email', '')
        
        if not domain:
            return Response({'error': 'Domain is required'}, status=status.HTTP_400_BAD_REQUEST)
        
        # Clean domain
        parsed = urlparse(f"http://{domain}")
        clean_domain = parsed.netloc or parsed.path
        
        workspace = Workspace.get_or_create_workspace(clean_domain)
        
        # Update metadata if provided
        if site_title:
            workspace.site_title = site_title
        if admin_email:
            workspace.admin_email = admin_email
        groq_api_key = request.data.get('groq_api_key', '')
        if groq_api_key:
            workspace.groq_api_key = groq_api_key
        workspace.save()
        
        return Response({
            'workspace_id': workspace.workspace_id,
            'domain': workspace.domain,
            'created': True
        })


@method_decorator(csrf_exempt, name='dispatch')
class DocumentUploadAPIView(APIView):
    """Handle document uploads"""
    parser_classes = [MultiPartParser, FormParser]
    
    def post(self, request):
        domain = request.data.get('domain')
        files = request.FILES.getlist('files')
        
        if not domain:
            return Response({'error': 'Domain is required'}, status=status.HTTP_400_BAD_REQUEST)
        
        if not files:
            return Response({'error': 'No files provided'}, status=status.HTTP_400_BAD_REQUEST)
        
        # Get or create workspace
        workspace = Workspace.get_or_create_workspace(domain)
        
        results = []
        vector_store = VectorStore()
        file_processor = FileProcessor()
        
        for file in files:
            try:
                # Validate file type
                filename = file.name
                ext = filename.split('.')[-1].lower()
                
                if ext not in ['pdf', 'docx', 'txt', 'csv']:
                    results.append({
                        'filename': filename,
                        'success': False,
                        'error': 'Unsupported file type'
                    })
                    continue
                
                # Save file temporarily
                file_content = file.read()
                
                # Extract text based on file type
                if ext == 'pdf':
                    text = file_processor.load_pdf(file_content)
                elif ext == 'docx':
                    text = file_processor.load_docx(file_content)
                elif ext == 'txt':
                    text = file_processor.load_txt(file_content)
                elif ext == 'csv':
                    text = file_processor.load_csv(file_content)
                
                if not text or len(text.strip()) < 10:
                    results.append({
                        'filename': filename,
                        'success': False,
                        'error': 'No readable text found'
                    })
                    continue
                
                # Chunk text
                chunks = file_processor.simple_chunk(text)
                metadatas = [
                    {
                        "filename": filename,
                        "workspace_id": workspace.workspace_id,
                        "chunk_index": i
                    } for i in range(len(chunks))
                ]
                
                # Add to vector store
                chunks_added = vector_store.add_documents(
                    workspace.workspace_id, chunks, metadatas
                )
                
                # Save document record
                document = Document.objects.create(
                    workspace=workspace,
                    filename=filename,
                    file_path='',  # Not storing files permanently
                    file_size=len(file_content),
                    file_type=ext,
                    chunks_count=chunks_added,
                    processed=True
                )
                
                results.append({
                    'filename': filename,
                    'success': True,
                    'chunks_added': chunks_added,
                    'document_id': document.id
                })
                
            except Exception as e:
                results.append({
                    'filename': filename,
                    'success': False,
                    'error': str(e)
                })
        
        return Response({
            'results': results,
            'workspace_id': workspace.workspace_id
        })


@method_decorator(csrf_exempt, name='dispatch')
class ChatAPIView(APIView):
    """Handle chat interactions"""
    
    def post(self, request):
        domain = request.data.get('domain')
        question = request.data.get('question')
        session_id = request.data.get('session_id', str(uuid.uuid4()))
        
        if not domain:
            return Response({'error': 'Domain is required'}, status=status.HTTP_400_BAD_REQUEST)
        
        if not question:
            return Response({'error': 'Question is required'}, status=status.HTTP_400_BAD_REQUEST)
        
        try:
            # Get workspace
            workspace = Workspace.objects.filter(domain=domain.lower()).first()
            if not workspace:
                return Response({
                    'error': 'Workspace not found. Please upload documents first.'
                }, status=status.HTTP_404_NOT_FOUND)
            
            # Get or create chat session
            chat_session, _ = ChatSession.objects.get_or_create(
                workspace=workspace,
                session_id=session_id,
                defaults={
                    'user_ip': self.get_client_ip(request),
                    'user_agent': request.META.get('HTTP_USER_AGENT', '')
                }
            )
            
            # Save user message
            ChatMessage.objects.create(
                session=chat_session,
                role='user',
                content=question
            )
            
            # Get answer from chat service
            groq_key = request.data.get('groq_api_key', '') or workspace.groq_api_key or ''
            chat_service = ChatService(groq_key=groq_key)
            answer, sources = chat_service.get_answer(workspace.workspace_id, question)
            
            # Save assistant message
            ChatMessage.objects.create(
                session=chat_session,
                role='assistant',
                content=answer
            )
            
            return Response({
                'answer': answer,
                'sources': sources,
                'session_id': session_id,
                'workspace_id': workspace.workspace_id
            })
            
        except Exception as e:
            return Response({
                'error': f'Chat service error: {str(e)}'
            }, status=status.HTTP_500_INTERNAL_SERVER_ERROR)
    
    def get_client_ip(self, request):
        x_forwarded_for = request.META.get('HTTP_X_FORWARDED_FOR')
        if x_forwarded_for:
            ip = x_forwarded_for.split(',')[0]
        else:
            ip = request.META.get('REMOTE_ADDR')
        return ip


class WorkspaceStatusAPIView(APIView):
    """Get workspace status and document count"""
    
    def get(self, request):
        domain = request.GET.get('domain')
        
        if not domain:
            return Response({'error': 'Domain is required'}, status=status.HTTP_400_BAD_REQUEST)
        
        workspace = Workspace.objects.filter(domain=domain.lower()).first()
        
        if not workspace:
            return Response({
                'exists': False,
                'documents_count': 0,
                'total_chunks': 0
            })
        
        documents = Document.objects.filter(workspace=workspace)
        total_chunks = sum(doc.chunks_count for doc in documents)
        
        return Response({
            'exists': True,
            'workspace_id': workspace.workspace_id,
            'documents_count': documents.count(),
            'total_chunks': total_chunks,
            'documents': [
                {
                    'id': doc.id,
                    'filename': doc.filename,
                    'file_type': doc.file_type,
                    'chunks_count': doc.chunks_count,
                    'uploaded_at': doc.uploaded_at
                } for doc in documents
            ]
        })


# Health check endpoint
def health_check(request):
    return JsonResponse({'status': 'healthy', 'service': 'AI Chatbot Backend'})