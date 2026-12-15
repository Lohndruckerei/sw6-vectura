<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Label;

use Shopware\Core\Content\Media\MediaService;
use Shopware\Core\Framework\Context;

/**
 * Paket- und Rücksendescheine als PDF im privaten Medienordner (nie öffentlich); geöffnet werden sie über die Admin-API
 * (`GET …/ld-vectura/label/{mediaId}`).
 */
class LabelMediaStore
{
    public function __construct(private readonly MediaService $mediaService)
    {
    }

    public function save(string $pdf, string $fileName, Context $context): string
    {
        return $context->scope(Context::SYSTEM_SCOPE, fn (Context $system): string => $this->mediaService->saveFile(
            $pdf,
            'pdf',
            'application/pdf',
            $fileName,
            $system,
            null,
            null,
            true,
        ));
    }

    public function load(string $mediaId, Context $context): string
    {
        return $context->scope(Context::SYSTEM_SCOPE, fn (Context $system): string => $this->mediaService->loadFile($mediaId, $system));
    }
}
