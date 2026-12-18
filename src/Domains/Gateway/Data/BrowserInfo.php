<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Data;

/**
 * The shopper's browser, as 3DS2 needs it for a frictionless
 * authentication: the client collects it and the package passes it on.
 */
final readonly class BrowserInfo
{
    public function __construct(
        public string $userAgent,
        public string $acceptHeader,
        public ?string $language = null,
        public ?int $colorDepth = null,
        public ?int $screenHeight = null,
        public ?int $screenWidth = null,
        public ?int $timeZoneOffset = null,
        public bool $javaEnabled = false,
    ) {}

    /**
     * From the API's snake_case shape.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $int = static fn (string $key): ?int => is_numeric($data[$key] ?? null) ? (int) $data[$key] : null;

        return new self(
            userAgent: is_string($data['user_agent'] ?? null) ? $data['user_agent'] : '',
            acceptHeader: is_string($data['accept_header'] ?? null) ? $data['accept_header'] : '',
            language: is_string($data['language'] ?? null) ? $data['language'] : null,
            colorDepth: $int('color_depth'),
            screenHeight: $int('screen_height'),
            screenWidth: $int('screen_width'),
            timeZoneOffset: $int('time_zone_offset'),
            javaEnabled: ($data['java_enabled'] ?? false) === true,
        );
    }

    /**
     * @return array{user_agent: string, accept_header: string, language: string|null, color_depth: int|null, screen_height: int|null, screen_width: int|null, time_zone_offset: int|null, java_enabled: bool}
     */
    public function toArray(): array
    {
        return [
            'user_agent' => $this->userAgent,
            'accept_header' => $this->acceptHeader,
            'language' => $this->language,
            'color_depth' => $this->colorDepth,
            'screen_height' => $this->screenHeight,
            'screen_width' => $this->screenWidth,
            'time_zone_offset' => $this->timeZoneOffset,
            'java_enabled' => $this->javaEnabled,
        ];
    }
}
