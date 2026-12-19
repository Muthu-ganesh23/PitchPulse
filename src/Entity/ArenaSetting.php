<?php

namespace App\Entity;

use App\Repository\ArenaSettingRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ArenaSettingRepository::class)]
class ArenaSetting
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?int $defaultPrice = null;

    #[ORM\Column(type: Types::TEXT)]
    private ?string $openingHours = null;

    #[ORM\Column]
    private array $defaultSlots = [];

    #[ORM\Column(type: Types::TEXT)]
    private ?string $facilities = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDefaultPrice(): ?int
    {
        return $this->defaultPrice;
    }

    public function setDefaultPrice(int $defaultPrice): static
    {
        $this->defaultPrice = $defaultPrice;

        return $this;
    }

    public function getOpeningHours(): ?string
    {
        return $this->openingHours;
    }

    public function setOpeningHours(string $openingHours): static
    {
        $this->openingHours = $openingHours;

        return $this;
    }

    public function getDefaultSlots(): array
    {
        return $this->defaultSlots;
    }

    public function setDefaultSlots(array $defaultSlots): static
    {
        $this->defaultSlots = $defaultSlots;

        return $this;
    }

    public function getFacilities(): ?string
    {
        return $this->facilities;
    }

    public function setFacilities(string $facilities): static
    {
        $this->facilities = $facilities;

        return $this;
    }
}
