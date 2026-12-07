<?php
/**
 * SisRel - Modal de Visualização de Arquivos e Documentos
 * Permite visualizar PDFs, imagens e links do Google Drive internamente
 * sem exibir ou abrir links diretamente na barra do navegador.
 */

declare(strict_types=1);

namespace SisRel;

require_once __DIR__ . '/../layout/icons.php';
?>
<div id="sisrelFileViewerModal" class="modal-overlay" style="display: none; z-index: 9999;" onclick="if(event.target === this) closeModal('sisrelFileViewerModal')">
  <div class="modal-container" style="max-width: 1200px; width: 95vw; height: 90vh; display: flex; flex-direction: column; padding: 0; overflow: hidden; background: #0f172a; border: 1px solid rgba(255, 255, 255, 0.12); box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.7);">
    
    <!-- Cabeçalho do Visualizador -->
    <div style="padding: 12px 20px; background: #1e293b; border-bottom: 1px solid rgba(255, 255, 255, 0.1); display: flex; align-items: center; justify-content: space-between; gap: 12px; shrink-0;">
      <div style="display: flex; align-items: center; gap: 10px; min-width: 0;">
        <div style="width: 32px; height: 32px; border-radius: 8px; background: rgba(239, 68, 68, 0.2); color: #f87171; display: flex; align-items: center; justify-content: center; shrink-0;">
          <?= icon('file-text', 18) ?>
        </div>
        <div style="min-width: 0;">
          <h3 id="fileViewerTitle" style="font-size: 0.9rem; font-weight: 700; color: #f8fafc; margin: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 650px;">
            Documento
          </h3>
          <span style="font-size: 0.72rem; color: #94a3b8; display: block; margin-top: 1px;">
            Visualizador Integrado SisRel • Sem redirecionamento externo
          </span>
        </div>
      </div>

      <!-- Ações do Cabeçalho -->
      <div style="display: flex; align-items: center; gap: 8px; shrink-0;">
        <button 
          type="button" 
          class="btn btn-secondary" 
          style="height: 32px; font-size: 0.78rem; padding: 0 12px; gap: 6px; background: rgba(255, 255, 255, 0.08); border-color: rgba(255, 255, 255, 0.15); color: #e2e8f0;"
          onclick="downloadViewerFile()"
          title="Baixar arquivo para o computador"
        >
          <?= icon('download', 14) ?>
          <span class="hidden-xs">Baixar</span>
        </button>

        <button 
          type="button" 
          class="btn btn-secondary" 
          style="height: 32px; width: 32px; padding: 0; display: flex; align-items: center; justify-content: center; background: rgba(239, 68, 68, 0.15); border-color: rgba(239, 68, 68, 0.3); color: #fca5a5;"
          onclick="closeModal('sisrelFileViewerModal')"
          title="Fechar Visualizador (ESC)"
        >
          <?= icon('x', 16) ?>
        </button>
      </div>
    </div>

    <!-- Área de Conteúdo do Documento -->
    <div style="flex: 1; position: relative; overflow: hidden; background: #090d16; display: flex; align-items: center; justify-content: center;">
      
      <!-- Indicador de Carregamento -->
      <div id="fileViewerLoading" style="position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; background: #090d16; color: #94a3b8; font-size: 0.85rem; z-index: 10;">
        <div style="width: 36px; height: 36px; border: 3px solid rgba(255, 255, 255, 0.1); border-top-color: #6366f1; border-radius: 50%; animation: spin 0.8s linear infinite; margin-bottom: 12px;"></div>
        <span>Carregando documento com segurança...</span>
      </div>

      <!-- Iframe para PDF e Google Drive /preview -->
      <iframe 
        id="fileViewerIframe" 
        src="about:blank" 
        style="width: 100%; height: 100%; border: none; display: none; background: #fff;"
        allow="autoplay"
      ></iframe>

      <!-- Wrapper para Imagens -->
      <div id="fileViewerImageWrapper" style="display: none; width: 100%; height: 100%; align-items: center; justify-content: center; overflow: auto; padding: 20px;">
        <img id="fileViewerImage" src="" alt="Prévia da imagem" style="max-width: 100%; max-height: 100%; object-fit: contain; border-radius: 6px; box-shadow: 0 10px 25px rgba(0,0,0,0.5);" />
      </div>

      <!-- Fallback quando não for possível renderizar no iframe -->
      <div id="fileViewerFallback" style="display: none; padding: 40px; text-align: center; color: #94a3b8; max-width: 480px;">
        <div style="font-size: 2rem; margin-bottom: 12px; color: #fbbf24;">⚠️</div>
        <p style="font-size: 0.9rem; color: #f1f5f9; font-weight: 600; margin-bottom: 8px;">Pré-visualização direta indisponível para este formato</p>
        <p style="font-size: 0.78rem; line-height: 1.4; margin-bottom: 16px;">O arquivo pode ser baixado com segurança diretamente para o seu computador.</p>
        <button type="button" class="btn btn-primary" onclick="downloadViewerFile()" style="margin: 0 auto;">
          <?= icon('download', 14) ?> Baixar Arquivo
        </button>
      </div>

    </div>

  </div>
</div>
<style>
@keyframes spin {
  to { transform: rotate(360deg); }
}
</style>
