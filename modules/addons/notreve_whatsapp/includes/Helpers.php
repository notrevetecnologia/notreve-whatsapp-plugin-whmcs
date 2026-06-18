<?php

namespace NotreveWhatsapp;

class Helpers
{
    public static function timeAgo(\DateTime $date): string
    {
        $diff = (new \DateTime())->diff($date);

        if ($diff->days > 0) {
            return $diff->days . ' dia(s) atrás';
        }
        if ($diff->h > 0) {
            return $diff->h . ' hora(s) atrás';
        }
        if ($diff->i > 0) {
            return $diff->i . ' minuto(s) atrás';
        }
        return 'agora';
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 2) . ' KB';
        }
        return $bytes . ' B';
    }

    public static function statusBadge(string $status): string
    {
        $map = [
            'pending'       => 'warning',
            'processing'    => 'info',
            'sent'          => 'success',
            'failed'        => 'danger',
            'cancelled'     => 'default',
            'waiting_retry' => 'warning',
            'valid'         => 'success',
            'invalid'       => 'danger',
            'checked'       => 'info',
        ];
        $class = $map[$status] ?? 'default';
        return '<span class="label label-' . $class . '">' . SecurityHelper::e($status) . '</span>';
    }

    public static function eventLabel(string $eventName): string
    {
        $map = [
            'invoice_created'           => 'Fatura Criada',
            'invoice_paid'              => 'Fatura Paga',
            'invoice_payment_reminder'  => 'Lembrete de Vencimento',
            'invoice_overdue'           => 'Fatura Vencida',
            'invoice_cancelled'         => 'Fatura Cancelada',
            'ticket_opened'             => 'Ticket Aberto',
            'ticket_reply'              => 'Ticket Respondido (Admin)',
            'ticket_user_reply'         => 'Ticket Respondido (Cliente)',
            'ticket_closed'             => 'Ticket Finalizado',
            'password_changed'          => 'Senha Alterada',
            'client_created'            => 'Cliente Criado',
            'order_created'             => 'Pedido Criado',
            'order_accepted'            => 'Pedido Aprovado',
            'service_activated'         => 'Serviço Ativado',
            'service_suspended'         => 'Serviço Suspenso',
            'service_unsuspended'       => 'Serviço Reativado',
            'service_terminated'        => 'Serviço Cancelado',
            'add_credit'                => 'Crédito Adicionado',
            'broadcast'                 => 'Comunicação em Massa',
            'test'                      => 'Teste de Envio',
            'client_login'              => 'Login Detectado',
            'quote_created'             => 'Cotação Criada',
            'quote_status_change'       => 'Status da Cotação Atualizado',
            'invoice_6_days_late'       => 'Fatura 6 Dias em Atraso',
            'invoice_15_days_late'      => 'Fatura 15 Dias em Atraso',
            'invoice_30_days_late'      => 'Fatura 30 Dias em Atraso (Aviso Final)',
            'domain_expiring_5_days'    => 'Domínio Expirando em 5 Dias',
            'order_pending_3_days'      => 'Pedido Pendente há 3 Dias',
            'service_suspended_45_days' => 'Serviço Suspenso há 45 Dias',
            'service_check_3_months'    => 'Follow-up 3 Meses Ativo',
            'birthday_client'           => 'Aniversário do Cliente',
            'autologin_link'            => 'Link de Acesso Seguro (SecureAutoLogin)',
            'phone_verification'        => 'Verificação de Número WhatsApp',
            'phone_validation'          => 'Validação /user/check',
        ];
        return $map[$eventName] ?? $eventName;
    }

    /**
     * Truncate a string for display.
     */
    public static function truncate(string $text, int $length = 80): string
    {
        if (mb_strlen($text) <= $length) {
            return $text;
        }
        return mb_substr($text, 0, $length) . '…';
    }
}
