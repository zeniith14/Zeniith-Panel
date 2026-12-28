<?php

namespace App\Support\Network;

final readonly class TopologyLinkData
{
    /**
     * @param  array<string, mixed>  $attributes  Attributi descrittivi del link (tipo, ruolo, tier, VLAN, ecc.).
     */
    public function __construct(
        public ?int $sourceNodeId,
        public ?int $targetNodeId,
        public ?int $sourcePortId,
        public ?int $targetPortId,
        public string $linkType,
        public array $attributes = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data  Dati validati dalla FormRequest.
     */
    public static function fromValidated(array $data): self
    {
        $ids = ['source_node_id', 'target_node_id', 'source_port_id', 'target_port_id'];

        return new self(
            isset($data['source_node_id']) ? (int) $data['source_node_id'] : null,
            isset($data['target_node_id']) ? (int) $data['target_node_id'] : null,
            isset($data['source_port_id']) ? (int) $data['source_port_id'] : null,
            isset($data['target_port_id']) ? (int) $data['target_port_id'] : null,
            (string) $data['link_type'],
            array_diff_key($data, array_flip($ids)),
        );
    }
}
