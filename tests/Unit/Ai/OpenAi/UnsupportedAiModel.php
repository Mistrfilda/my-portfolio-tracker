<?php

declare(strict_types = 1);

namespace App\Test\Unit\Ai\OpenAi;

use App\Ai\AiModel;

enum UnsupportedAiModel implements AiModel
{

	case OTHER;

}
