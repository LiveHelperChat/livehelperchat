<?php

namespace LiveHelperChat\Mcp\Attribute;

/**
 * Marks a tool method that is available to the built-in AI Help assistant only.
 *
 * The MCP SDK registers `#[McpTool]` methods only, so a method carrying this attribute instead is
 * never listed or callable on the external `aimcp/mcp` endpoint. `ToolRunner` (the in-process
 * runner used by AI Help) and `ServerFactory::tools(true)` recognise it.
 *
 * Arguments are read via `ReflectionAttribute::getArguments()` and the attribute is never
 * instantiated, so it works even before `composer dump-autoload -o` picks up this class.
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class LocalTool
{
    /** @var string */
    public $name;

    /**
     * @param string $name Tool name exposed to the AI model.
     */
    public function __construct($name)
    {
        $this->name = (string)$name;
    }
}
