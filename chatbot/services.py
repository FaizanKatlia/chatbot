import os
import io
import uuid
from typing import List, Dict
from django.conf import settings
import logging, traceback
logger = logging.getLogger(__name__)

# NumPy compatibility
import numpy as np
if not hasattr(np, "float_"):
    np.float_ = np.float64

# Imports
import chromadb
from sentence_transformers import SentenceTransformer
from pypdf import PdfReader
import docx2txt
from groq import Groq

class FileProcessor:
    """Handle file processing and text extraction"""
    
    @staticmethod
    def load_pdf(file_content: bytes) -> str:
        reader = PdfReader(io.BytesIO(file_content))
        texts = []
        for page in reader.pages:
            try:
                texts.append(page.extract_text() or "")
            except Exception:
                pass
        return "\n".join(texts)

    @staticmethod
    def load_docx(file_content: bytes) -> str:
        tmp_path = f"/tmp/{uuid.uuid4()}.docx"
        try:
            with open(tmp_path, "wb") as f:
                f.write(file_content)
            text = docx2txt.process(tmp_path) or ""
            os.remove(tmp_path)
            return text
        except Exception:
            try:
                os.remove(tmp_path)
            except:
                pass
            return ""

    @staticmethod
    def load_txt(file_content: bytes, encoding: str = "utf-8") -> str:
        try:
            return file_content.decode(encoding, errors="ignore")
        except Exception:
            return file_content.decode("latin-1", errors="ignore")

    @staticmethod
    def load_csv(file_content: bytes, encoding: str = "utf-8") -> str:
        try:
            return file_content.decode(encoding, errors="ignore")
        except Exception:
            return file_content.decode("latin-1", errors="ignore")

    @staticmethod
    def simple_chunk(text: str, chunk_size: int = None, overlap: int = None) -> List[str]:
        chunk_size = chunk_size or settings.CHUNK_SIZE
        overlap = overlap or settings.CHUNK_OVERLAP
        
        chunks = []
        start = 0
        n = len(text)
        while start < n:
            end = min(start + chunk_size, n)
            chunk = text[start:end]
            chunks.append(chunk)
            if end == n:
                break
            start = max(0, end - overlap)
        return [c.strip() for c in chunks if len(c.strip()) > 5]

class VectorStore:
    """Vector store wrapper using Chroma"""
    
    def __init__(self):
        self.client = chromadb.PersistentClient(path=settings.CHROMA_PERSIST_DIR)
        self._embedder = None

    def get_embedder(self):
        if self._embedder is None:
            self._embedder = SentenceTransformer(settings.EMBEDDING_MODEL)
        return self._embedder

    def _collection_name(self, workspace_id: str) -> str:
        safe = "".join(ch if ch.isalnum() or ch in ("-", "_") else "-" for ch in workspace_id)
        return f"kb_{safe.lower()}"

    def get_or_create_collection(self, workspace_id: str):
        name = self._collection_name(workspace_id)
        return self.client.get_or_create_collection(name=name)

    def add_documents(self, workspace_id: str, chunks: List[str], metadatas: List[Dict]) -> int:
        col = self.get_or_create_collection(workspace_id)
        ids = [str(uuid.uuid4()) for _ in chunks]
        embedder = self.get_embedder()
        embeddings = embedder.encode(chunks, normalize_embeddings=True).tolist()
        col.add(ids=ids, documents=chunks, metadatas=metadatas, embeddings=embeddings)
        return len(ids)

    def similarity_search(self, workspace_id: str, query: str, k: int = None) -> List[Dict]:
        k = k or settings.TOP_K
        col = self.get_or_create_collection(workspace_id)
        embedder = self.get_embedder()
        query_emb = embedder.encode([query], normalize_embeddings=True).tolist()
        res = col.query(query_embeddings=query_emb, n_results=k)
        
        out = []
        if res and res.get("documents"):
            docs = res["documents"][0]
            metas = res.get("metadatas", [[]])[0]
            dists = res.get("distances") or [[]]
            for i, txt in enumerate(docs):
                out.append({
                    "text": txt,
                    "metadata": metas[i] if i < len(metas) else {},
                    "score": dists[0][i] if dists and dists[0] else None,
                })
        return out[:k]

class ChatService:
    """Handle chat interactions with Groq LLM"""
    
    def __init__(self, groq_key=None):
        key = groq_key or settings.GROQ_API_KEY
        if not key:
            raise ValueError("GROQ_API_KEY is not configured")
        self.client = Groq(api_key=key)
        self.vector_store = VectorStore()

    def rag_prompt(self, context_blocks: List[str], question: str) -> List[Dict[str, str]]:
        context = "\n\n".join(context_blocks)
        if len(context) > settings.MAX_CONTEXT_CHARS:
            context = context[:settings.MAX_CONTEXT_CHARS]
        
        system = (
       """
            You are a helpful assistant. Answer questions based on the provided context.
            If the answer is clearly in the context, answer it fully and helpfully.
            If the user asks something completely unrelated to the context, politely say you can only help with topics from the provided documents.
            For greetings, respond naturally and politely.
	    """
        )
        user = f"Context:\n{context}\n\nQuestion: {question}\n"
        
        return [
            {"role": "system", "content": system},
            {"role": "user", "content": user},
        ]

    def ask_llm(self, messages: List[Dict[str, str]]) -> str:
        try:
            resp = self.client.chat.completions.create(
                model=settings.GROQ_MODEL,
                messages=messages,
                temperature=0.2,
                max_tokens=800,
            )
            return resp.choices[0].message.content.strip()
        except Exception as e:
            return f"Sorry, I encountered an error: {str(e)}"

    def get_answer(self, workspace_id: str, question: str) -> tuple:
        """Get answer from knowledge base"""
        # Search for relevant documents
        hits = self.vector_store.similarity_search(workspace_id, question)
        
        context_blocks = []
        sources = []
        
        if hits:
            for h in hits:
                src = h.get("metadata", {}).get("filename", "unknown")
                snippet = h["text"].strip()
                context_blocks.append(f"[Source: {src}]\n{snippet}")
                if src not in sources:
                    sources.append(src)
        else:
            context_blocks = ["No matching documents found in the knowledge base."]

        # Generate response
        messages = self.rag_prompt(context_blocks, question)
        answer = self.ask_llm(messages)
        
        return answer, sources
