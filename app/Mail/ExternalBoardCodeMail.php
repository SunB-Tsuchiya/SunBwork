<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** 在籍ボード外部公開: 認証コード通知（プレーンテキスト） */
class ExternalBoardCodeMail extends Mailable
{
    public function __construct(
        public readonly string $code,
        public readonly int $validMinutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '【サン・ブレーン】在籍ボード 認証コード');
    }

    public function content(): Content
    {
        return new Content(text: 'emails.external_board_code');
    }
}
