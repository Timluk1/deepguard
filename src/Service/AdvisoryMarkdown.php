<?php

declare(strict_types=1);

namespace App\Service;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Block\IndentedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\ListBlock;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Node\Block\Document;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\StringContainerInterface;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\HtmlRenderer;

final class AdvisoryMarkdown
{
    private const REMEDIATION_HEADING = '/^(?:patch(?:es)?|fix(?:es)?|fixed versions?|resolution|solution|remediation|recommendations?|mitigations?|workarounds?|upgrad(?:e|ing))\b/i';
    private const IMPACT_HEADING = '/^(?:impact|description|overview|summary|background|vulnerability description)\s*[:.]?$/i';
    private const AFFECTED_HEADING = '/^(?:affected|impacted|vulnerable)(?: (?:versions?|releases?|packages?|components?|plugins?|products?|systems?|configurations?|users?))?\s*[:.]?$/i';
    private const REPRODUCTION_TEXT = '/\b(?:proof[- ]of[- ]concept|poc|(?:example|sample|following) payload|payload below|reproduc(?:e|tion)|exploit(?:ation)? (?:steps|code|example)|steps to (?:trigger|exploit)|attack (?:steps|example))\b/i';
    private const OPERATIONAL_TEXT = '/(?:^|[.!?]\s+)(?:run|send|submit|execute|inject|craft)\s|\b(?:curl|wget)\s+(?:-|\w+:\/\/)|\b(?:send|submit|craft) (?:an? |the )?(?:HTTP |POST |GET )?request\b/i';

    private readonly MarkdownParser $parser;
    private readonly HtmlRenderer $renderer;

    public function __construct()
    {
        $environment = new Environment([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            'max_delimiters_per_line' => 200,
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());

        $this->parser = new MarkdownParser($environment);
        $this->renderer = new HtmlRenderer($environment);
    }

    /** @return array{impact: string, affected: string, remediation: string} */
    public function render(?string $details): array
    {
        if (null === $details || '' === trim($details)) {
            return ['impact' => '', 'affected' => '', 'remediation' => ''];
        }

        $source = $this->parser->parse(mb_substr($details, 0, 40_000));
        $sections = ['impact' => new Document(), 'affected' => new Document(), 'remediation' => new Document()];
        $section = 'impact';
        foreach (iterator_to_array($source->children(), false) as $block) {
            if ($block instanceof Heading) {
                $heading = trim(self::text($block));
                $section = match (true) {
                    1 === preg_match(self::REMEDIATION_HEADING, $heading) => 'remediation',
                    1 === preg_match(self::AFFECTED_HEADING, $heading) => 'affected',
                    1 === preg_match(self::IMPACT_HEADING, $heading) => 'impact',
                    default => null,
                };
            } elseif (null !== $section && ($block instanceof Paragraph || $block instanceof ListBlock)) {
                $sections[$section]->appendChild($block);
            }
        }

        return [
            'impact' => $this->renderSection($sections['impact'], defensiveSteps: false),
            'affected' => $this->renderSection($sections['affected'], defensiveSteps: false),
            'remediation' => $this->renderSection($sections['remediation'], defensiveSteps: true),
        ];
    }

    private function renderSection(Document $document, bool $defensiveSteps): string
    {
        foreach (iterator_to_array($document->iterator(), false) as $node) {
            if ($node instanceof Image || $node instanceof FencedCode || $node instanceof IndentedCode
                || (!$defensiveSteps && $node instanceof ListBlock && ListBlock::TYPE_ORDERED === $node->getListData()->type)
                || ($node instanceof Paragraph && self::containsReproduction(self::text($node), $defensiveSteps))
            ) {
                $node->detach();
            } elseif ($node instanceof Link) {
                $node->replaceWith(new Text(self::text($node)));
            }
        }

        return trim((string) $this->renderer->renderDocument($document));
    }

    private static function containsReproduction(string $text, bool $defensiveSteps): bool
    {
        return 1 === preg_match(self::REPRODUCTION_TEXT, $text)
            || (!$defensiveSteps && 1 === preg_match(self::OPERATIONAL_TEXT, $text));
    }

    private static function text(Node $node): string
    {
        $text = '';
        foreach ($node->iterator() as $child) {
            if ($child instanceof StringContainerInterface) {
                $text .= $child->getLiteral();
            }
        }

        return $text;
    }
}
