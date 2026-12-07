<?php
/**
 * Constantes da Aplicação SISAP
 */

const GUIDE_TYPES = [
    'Contratações',
    'Faltas',
    'Movimentações',
    'Afastamentos',
    'Alteração de Carga horária',
    'Outras Situações'
];

const ADM_OPTIONS = ['01', '02', '03', '04', '05', '06', '07'];

const ANALYSIS_STATUS_OPTIONS = [
    'Taxado',
    'Pendente - Corrigir e Reenviar',
    'Doc. Duplicidade',
    'Nada a Ser Taxado'
];

const DEFAULT_STRUCTURED_OPTIONS_TAXACAO_INSPECAO = [
    ['label' => 'Doc. Validado', 'color' => 'green'],
    ['label' => 'Pendente - Corrigir e Reenviar', 'color' => 'red'],
    ['label' => 'Doc. Duplicidade', 'color' => 'gray'],
    ['label' => 'Doc. Taxador', 'color' => 'yellow'],
    ['label' => 'Reenviar', 'color' => 'indigo']
];

const DEFAULT_STRUCTURED_OPTIONS_TAXACAO_TAXADOR = [
    ['label' => 'Taxado', 'color' => 'green'],
    ['label' => 'Taxado Parcialmente', 'color' => 'cyan'],
    ['label' => 'Pendente - Corrigir e Reenviar', 'color' => 'red'],
    ['label' => 'Doc. Duplicidade', 'color' => 'gray'],
    ['label' => 'Reenviar', 'color' => 'orange'],
    ['label' => 'PASEP Gerado', 'color' => 'blue'],
    ['label' => 'Inconsistência', 'color' => 'red'],
    ['label' => 'Doc. Inspetor', 'color' => 'yellow'],
    ['label' => 'Nada a Ser Taxado', 'color' => 'gray']
];

const DEFAULT_STRUCTURED_OPTIONS_GUIAS = [
    ['label' => 'Taxado', 'color' => 'green'],
    ['label' => 'Pendente - Corrigir e Reenviar', 'color' => 'red'],
    ['label' => 'Não Trabalhado - Reenviar', 'color' => 'yellow'],
    ['label' => 'Doc. Duplicidade', 'color' => 'gray'],
    ['label' => 'Nada a Ser Taxado', 'color' => 'gray']
];

const DEFAULT_DOC_TYPES_LIST = [
    'Quadro Informativo - QI',
    'Convocação de Candidato',
    'Folha de Ponto / Frequência',
    'Declaração de Tempo de Serviço',
    'Atestado Médico / Licença Saúde',
    'Termo de Posse / Exercício',
    'Comprovante de Escolaridade',
    'Escala de Férias Regulamentares',
    'Outros Documentos Oficiais'
];

function formatMasp($masp): string {
    $d = preg_replace('/\D/', '', (string)$masp);
    if (strlen($d) === 8) {
        return substr($d, 0, 1) . '.' . substr($d, 1, 3) . '.' . substr($d, 4, 3) . '-' . substr($d, 7);
    } elseif (strlen($d) === 7) {
        return substr($d, 0, 3) . '.' . substr($d, 3, 3) . '-' . substr($d, 6);
    }
    return (string)$masp;
}

function getStatusColorClass(string $colorName): array {
    switch ($colorName) {
        case 'green':
            return [
                'badge' => 'bg-emerald-100 text-emerald-950 border border-emerald-300',
                'select' => 'bg-emerald-50 text-emerald-950 border-emerald-300',
                'dot' => 'bg-emerald-500',
                'text' => 'text-emerald-700',
                'hex' => '#10b981'
            ];
        case 'red':
            return [
                'badge' => 'bg-red-100 text-red-950 border border-red-300',
                'select' => 'bg-red-50 text-red-950 border-red-300',
                'dot' => 'bg-red-500',
                'text' => 'text-red-700',
                'hex' => '#ef4444'
            ];
        case 'yellow':
        case 'amber':
            return [
                'badge' => 'bg-amber-100 text-amber-950 border border-amber-300',
                'select' => 'bg-amber-50 text-amber-950 border-amber-300',
                'dot' => 'bg-amber-500',
                'text' => 'text-amber-800',
                'hex' => '#f59e0b'
            ];
        case 'blue':
            return [
                'badge' => 'bg-blue-100 text-blue-950 border border-blue-300',
                'select' => 'bg-blue-50 text-blue-950 border-blue-300',
                'dot' => 'bg-blue-500',
                'text' => 'text-blue-800',
                'hex' => '#3b82f6'
            ];
        case 'orange':
            return [
                'badge' => 'bg-orange-100 text-orange-950 border border-orange-300',
                'select' => 'bg-orange-50 text-orange-950 border-orange-300',
                'dot' => 'bg-orange-500',
                'text' => 'text-orange-800',
                'hex' => '#f97316'
            ];
        case 'purple':
            return [
                'badge' => 'bg-purple-100 text-purple-950 border border-purple-300',
                'select' => 'bg-purple-50 text-purple-950 border-purple-300',
                'dot' => 'bg-purple-500',
                'text' => 'text-purple-800',
                'hex' => '#8b5cf6'
            ];
        case 'cyan':
            return [
                'badge' => 'bg-cyan-100 text-cyan-950 border border-cyan-300',
                'select' => 'bg-cyan-50 text-cyan-950 border-cyan-300',
                'dot' => 'bg-cyan-500',
                'text' => 'text-cyan-800',
                'hex' => '#06b6d4'
            ];
        case 'gray':
        default:
            return [
                'badge' => 'bg-gray-100 text-gray-800 border border-gray-300',
                'select' => 'bg-gray-50 text-gray-800 border-gray-300',
                'dot' => 'bg-gray-400',
                'text' => 'text-gray-700',
                'hex' => '#6b7280'
            ];
    }
}
