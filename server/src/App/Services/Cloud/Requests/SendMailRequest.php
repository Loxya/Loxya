<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud\Requests;

use Loxya\Support\File\File;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/** Envoie un e-mail au nom de l'instance. */
final class SendMailRequest extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    /**
     * @param list<string>    $recipients  Les adresses des destinataires.
     * @param string          $subject     Le sujet du message.
     * @param string          $content     Le contenu du message, en HTML.
     * @param string|null     $replyTo     L'adresse à laquelle répondre, s'il y en a une.
     * @param list<File>|null $attachments Les pièces jointes, s'il y en a.
     */
    public function __construct(
        private readonly array $recipients,
        private readonly string $subject,
        private readonly string $content,
        private readonly string|null $replyTo = null,
        private readonly array|null $attachments = null,
    ) {}

    #[\Override]
    public function resolveEndpoint(): string
    {
        return '/mail';
    }

    protected function defaultBody(): array
    {
        $body = [
            'recipients' => $this->recipients,
            'subject' => $this->subject,
            'content' => $this->content,
        ];

        if ($this->replyTo !== null) {
            $body['replyTo'] = $this->replyTo;
        }

        if (!empty($this->attachments)) {
            $body['attachments'] = array_map(
                static fn (File $attachment): array => [
                    'filename' => $attachment->getName(),
                    'type' => $attachment->getMimeType(),
                    'base64Content' => base64_encode($attachment->getContent()),
                ],
                $this->attachments,
            );
        }

        return $body;
    }
}
