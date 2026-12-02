<?php

namespace App\Services;

use App\Services\WhatsApp\WhatsAppClient;

/**
 * 1.1.15 — o lembrete diário "contas que vencem hoje" NÃO é mais disparado por iniciativa do sistema (proteção central
 * contra mensagens espontâneas). As contas do dia seguem para quem aceita lembretes junto com a resposta à primeira
 * pergunta ou lançamento do dia (WhatsApp\DailyDigest). Mantido para compatibilidade com o cron antigo: não envia nada.
 */
class Reminders
{
    public function __construct(private readonly WhatsAppClient $wa) {}

    public function send(): int
    {
        return 0;
    }
}
