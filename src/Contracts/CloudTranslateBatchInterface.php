<?php

namespace Wazza\DomTranslate\Contracts;

/**
 * A provider that can translate several phrases with one API request.
 * Separate from CloudTranslateInterface, so that existing custom providers keep working without it.
 */
interface CloudTranslateBatchInterface extends CloudTranslateInterface
{
    /**
     * Translate several phrases with one API request.
     *
     * @param array<int|string, string> $phrases The phrases to be translated
     * @param string|null $langdest The destination language code in ISO-639-1 - i.e. fr
     * @param string|null $langsrc The source language code in ISO-639-1 - i.e. en
     * @return array<int|string, string> The translations, with the same keys as the phrases
     * @throws \Exception if any of the phrases could not be translated
     */
    public function cloudTranslateBatch(array $phrases, ?string $langdest = null, ?string $langsrc = null): array;
}
