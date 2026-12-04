<?php

declare(strict_types=1);

namespace AnzuSystems\CoreDamBundle\Model\Dto\AssetFile;

use AnzuSystems\SerializerBundle\Attributes\Serialize;
use AnzuSystems\CoreDamBundle\App;

final class AssetFileSysSourceCropDto
{
    #[Serialize]
    private int $x = App::ZERO;

    #[Serialize]
    private int $y = App::ZERO;

    #[Serialize]
    private int $width = App::ZERO;

    #[Serialize]
    private int $height = App::ZERO;

    public function getX(): int
    {
        return $this->x;
    }

    public function setX(int $x): self
    {
        $this->x = $x;

        return $this;
    }

    public function getY(): int
    {
        return $this->y;
    }

    public function setY(int $y): self
    {
        $this->y = $y;

        return $this;
    }

    public function getWidth(): int
    {
        return $this->width;
    }

    public function setWidth(int $width): self
    {
        $this->width = $width;

        return $this;
    }

    public function getHeight(): int
    {
        return $this->height;
    }

    public function setHeight(int $height): self
    {
        $this->height = $height;

        return $this;
    }
}
