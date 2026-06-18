<?php

namespace NotreveWhatsapp;

class QueueWorker
{
    private int $limitPerRun;
    private int $sleepBetween;
    private int $retryDelayMinutes;

    public function __construct()
    {
        $this->limitPerRun       = (int) SettingsService::get('queue_limit_per_run', 20);
        $this->sleepBetween      = (int) SettingsService::get('queue_sleep_between_messages', 2);
        $this->retryDelayMinutes = (int) SettingsService::get('queue_retry_delay_minutes', 30);
    }

    /**
     * Main processing loop called by cron.php
     */
    public function run(): void
    {
        try { Installer::ensureNewTables(); } catch (\Throwable $ignored) {}

        if (!SettingsService::isEnabled()) {
            return;
        }

        if (!SettingsService::isQueueEnabled()) {
            return;
        }

        $items = QueueService::getPending($this->limitPerRun);

        foreach ($items as $item) {
            $this->processItem($item);

            if ($this->sleepBetween > 0) {
                sleep($this->sleepBetween);
            }
        }
    }

    /**
     * Immediately process a single queue item by ID.
     * Returns ['success' => bool, 'message' => string].
     */
    public function processSingleById(int $id): array
    {
        try { Installer::ensureNewTables(); } catch (\Throwable $ignored) {}

        if (!SettingsService::isEnabled()) {
            return ['success' => false, 'message' => 'Plugin desativado nas configurações.'];
        }

        $item = QueueService::getById($id);
        if (!$item) {
            return ['success' => false, 'message' => 'Item não encontrado na fila.'];
        }

        if (!in_array($item->status, ['pending', 'waiting_retry', 'failed'], true)) {
            return ['success' => false, 'message' => 'Somente itens pendentes, aguardando retry ou com falha podem ser enviados manualmente.'];
        }

        // Reset so processItem starts with attempts=0
        QueueService::requeue($id);
        $item = QueueService::getById($id);

        $this->processItem($item);

        $updated = QueueService::getById($id);
        if ($updated && $updated->status === 'sent') {
            return ['success' => true, 'message' => 'Mensagem enviada com sucesso!'];
        }

        $error = ($updated->last_error ?? '') ?: 'Falha no envio.';

        // Translate common internal errors to actionable Portuguese messages
        if (stripos($error, 'No available instance') !== false) {
            $error = 'Nenhuma instância disponível. Causas possíveis: (1) nenhuma instância ativa, (2) o campo "Eventos Permitidos" da instância não inclui "broadcast", ou (3) limite de envios por minuto/dia atingido. Verifique em Instâncias e ative o Debug para mais detalhes.';
        } elseif (stripos($error, 'Invalid or missing phone') !== false) {
            $error = 'Telefone inválido ou ausente para este cliente.';
        }

        return ['success' => false, 'message' => $error];
    }

    private function processItem(object $item): void
    {
        QueueService::markProcessing($item->id);

        // Resolve human-readable client name once for all log entries in this item
        $clientName = $this->resolveClientName((int)($item->client_id ?? 0));

        $attempts    = (int) $item->attempts + 1;
        $maxAttempts = (int) $item->max_attempts;

        $instance = InstanceSelector::select($item->event_name, $item->instance_id ? (int) $item->instance_id : null);

        if (!$instance) {
            QueueService::markWaitingRetry(
                $item->id,
                'No available instance.',
                $attempts,
                $this->retryDelayMinutes
            );
            return;
        }

        $client = new ApiClient(
            $instance->api_base_url,
            $instance->api_token,
            $instance->instance_id ?? ''
        );

        // Use current client phone/override on send/re-send, then resolve the real WhatsApp number.
        $sourcePhone = PhoneResolverService::sourcePhoneForQueueItem($item);
        $resolved = PhoneResolverService::resolveForSending((int)($item->client_id ?? 0), $sourcePhone, $client, false, [
            'queue_id' => $item->id,
            'event_name' => $item->event_name ?? null,
            'client_name' => $clientName,
            'instance_id' => $instance->id ?? null,
        ]);
        if (empty($resolved['success']) || empty($resolved['phone'])) {
            $error = $resolved['message'] ?? 'Invalid or missing WhatsApp phone number.';
            $source = $resolved['source'] ?? '';

            if ($source === 'api_error' && $attempts < $maxAttempts) {
                QueueService::markWaitingRetry($item->id, $error, $attempts, $this->retryDelayMinutes);
            } else {
                QueueService::markFailed($item->id, $error, $attempts);
            }

            LogService::log([
                'queue_id'      => $item->id,
                'event_name'    => $item->event_name,
                'client_id'     => $item->client_id,
                'client_name'   => $clientName,
                'instance_id'   => $instance->id,
                'phone'         => $sourcePhone,
                'status'        => ($source === 'api_error' && $attempts < $maxAttempts) ? 'waiting_retry' : 'failed',
                'error_message' => $error,
                'created_at'    => date('Y-m-d H:i:s'),
            ]);
            return;
        }

        $phone = (string)$resolved['phone'];
        $originalNormalized = PhoneHelper::normalize($sourcePhone, SettingsService::get('default_country_code', '55')) ?: (string)($item->phone ?? '');

        // Persist the resolved phone into this queue item so logs/UI reflect the number actually used.
        if ($phone !== (string)($item->phone ?? '')) {
            QueueService::updatePhone($item->id, $phone, $resolved['rule_used'] ?? null, $originalNormalized);
            if (($item->event_name ?? '') === 'phone_verification' && !empty($item->client_id)) {
                try {
                    \Illuminate\Database\Capsule\Manager::table('mod_notreve_whatsapp_verifications')
                        ->where('client_id', (int)$item->client_id)
                        ->where('verified', 0)
                        ->update(['phone' => $phone, 'updated_at' => date('Y-m-d H:i:s')]);
                } catch (\Throwable $ignored) {}
            }
        }

        $tmpPdf = null; // temp file generated by PdfService — must be deleted after send
        try {
            if ($item->message_type === 'document') {
                // Generate PDF on-the-fly if this is an invoice item
                if (!empty($item->invoice_id)) {
                    $tmpPdf = PdfService::invoicePdf((int) $item->invoice_id);
                }

                $filePath = $tmpPdf ?? ($item->attachment_path ?: null);

                if ($filePath) {
                    $caption = $item->message;
                    // Always include the invoice link in the caption even when PDF is attached
                    if (!empty($item->invoice_id) && strpos($caption, 'viewinvoice.php') === false) {
                        $url = TemplateParser::getInvoiceUrl((int) $item->invoice_id);
                        if ($url) {
                            $caption .= "\n\n" . $url;
                        }
                    }
                    $result = $client->sendDocument($phone, $filePath, $caption);
                } elseif (SettingsService::get('send_message_if_pdf_fails', '1') === '1') {
                    // PDF unavailable — fall back to sending as text
                    $result = $client->sendText($phone, $item->message);
                } else {
                    QueueService::markFailed($item->id, 'PDF generation unavailable.', $attempts);
                    return;
                }
            } else {
                $result = $client->sendText($phone, $item->message);
            }
        } catch (\Throwable $e) {
            $result = [
                'success'       => false,
                'http_code'     => 0,
                'response_body' => '',
                'error_message' => $e->getMessage(),
                'raw'           => [],
            ];
        } finally {
            // Always clean up the temp PDF file regardless of success or failure
            if ($tmpPdf && file_exists($tmpPdf)) {
                @unlink($tmpPdf);
            }
        }

        // Log attempt
        LogService::logAttempt([
            'queue_id'       => $item->id,
            'instance_id'    => $instance->id,
            'attempt_number' => $attempts,
            'status'         => $result['success'] ? 'sent' : 'failed',
            'http_code'      => $result['http_code'],
            'response_body'  => SecurityHelper::stripToken(
                substr($result['response_body'] ?? '', 0, 65000),
                $instance->api_token
            ),
            'error_message'  => $result['error_message'],
            'created_at'     => date('Y-m-d H:i:s'),
        ]);

        if ($result['success']) {
            QueueService::markSent($item->id, $attempts);
            LogService::log([
                'queue_id'            => $item->id,
                'event_name'          => $item->event_name,
                'client_id'           => $item->client_id,
                'client_name'         => $clientName,
                'instance_id'         => $instance->id,
                'phone'               => $phone,
                'message_type'        => $item->message_type,
                'message'             => $item->message,
                'attachment_name'     => $item->attachment_name,
                'whatsapp_message_id' => $result['message_id'] ?? null,
                'status'              => 'sent',
                'http_code'           => $result['http_code'],
                'response_body'       => SecurityHelper::stripToken(
                    substr($result['response_body'] ?? '', 0, 65000),
                    $instance->api_token
                ),
                'created_at'          => date('Y-m-d H:i:s'),
                'sent_at'             => date('Y-m-d H:i:s'),
            ]);

            InstanceService::updateStatus($instance->id, 'connected');
        } else {
            InstanceService::updateStatus($instance->id, 'error', $result['error_message']);

            if ($attempts >= $maxAttempts) {
                QueueService::markFailed($item->id, $result['error_message'], $attempts);
                LogService::log([
                    'queue_id'      => $item->id,
                    'event_name'    => $item->event_name,
                    'client_id'     => $item->client_id,
                    'client_name'   => $clientName,
                    'instance_id'   => $instance->id,
                    'phone'         => $phone,
                    'status'        => 'failed',
                    'http_code'     => $result['http_code'],
                    'response_body' => SecurityHelper::stripToken(
                        substr($result['response_body'] ?? '', 0, 65000),
                        $instance->api_token
                    ),
                    'error_message' => $result['error_message'],
                    'created_at'    => date('Y-m-d H:i:s'),
                ]);
            } else {
                QueueService::markWaitingRetry(
                    $item->id,
                    $result['error_message'],
                    $attempts,
                    $this->retryDelayMinutes
                );
            }
        }
    }

    private function resolveClientName(int $clientId): ?string
    {
        if (!$clientId) {
            return null;
        }
        try {
            $c = \Illuminate\Database\Capsule\Manager::table('tblclients')
                ->where('id', $clientId)
                ->first(['firstname', 'lastname', 'companyname']);

            if (!$c) {
                return null;
            }

            $name = trim(($c->firstname ?? '') . ' ' . ($c->lastname ?? ''));
            if (!empty($c->companyname)) {
                $name .= ($name ? ' / ' : '') . $c->companyname;
            }
            return $name ?: null;
        } catch (\Exception $e) {
            return null;
        }
    }
}
