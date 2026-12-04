<?php

namespace MasterCore\PluginRuntime\Publication;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

final readonly class PublicationActor
{
    public function __construct(
        public string $type,
        public string $id,
        public ?Authenticatable $principal = null,
    )
    {
        if ($type === '' || strlen($type) > 191 || $id === '' || strlen($id) > 191 || preg_match('/[\x00-\x1F\x7F]/', $id)) {
            throw new InvalidArgumentException('Publication actor identity is invalid.');
        }
    }

    public static function fromPrincipal(Authenticatable $principal): self
    {
        $type = $principal instanceof Model ? $principal->getMorphClass() : $principal::class;

        return new self($type, (string) $principal->getAuthIdentifier(), $principal);
    }
}
