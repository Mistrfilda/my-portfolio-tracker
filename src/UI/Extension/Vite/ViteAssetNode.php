<?php

declare(strict_types = 1);

namespace App\UI\Extension\Vite;

use Generator;
use Latte\Compiler\Node;
use Latte\Compiler\Nodes\Php\ExpressionNode;
use Latte\Compiler\Nodes\Php\ModifierNode;
use Latte\Compiler\Nodes\StatementNode;
use Latte\Compiler\PrintContext;
use Latte\Compiler\Tag;

final class ViteAssetNode extends StatementNode
{

	public ExpressionNode $expression;

	public ModifierNode $modifier;

	private bool $stylesheet;

	public static function create(Tag $tag): self
	{
		$tag->outputMode = $tag::OutputKeepIndentation;
		$tag->expectArguments();

		$node = new self();
		$node->stylesheet = $tag->name === 'viteCss';
		$node->expression = $tag->parser->parseUnquotedStringOrExpression();
		$node->modifier = $tag->parser->parseModifier();
		$node->modifier->escape = false;

		return $node;
	}

	public function print(PrintContext $context): string
	{
		return $context->format(
			"echo %modify(\$this->global->viteAssets->%raw(%node)) %line;\n",
			$this->modifier,
			$this->stylesheet ? 'getCssAssets' : 'getJsAssets',
			$this->expression,
			$this->position,
		);
	}

	/**
	 * @return Generator<Node>
	 */
	public function &getIterator(): Generator
	{
		yield $this->expression;
		yield $this->modifier;
	}

}
