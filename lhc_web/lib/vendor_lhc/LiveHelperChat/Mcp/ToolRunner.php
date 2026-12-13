<?php

namespace LiveHelperChat\Mcp;

use Mcp\Server\Exception\ToolCallException;

/**
 * In-process MCP tool discovery and execution for the built-in AI Help assistant.
 *
 * Scans `LiveHelperChat\Mcp\Tools` via PHP reflection, supporting both `Mcp\Capability\Attribute\*`
 * and `Mcp\Server\Capability\Attribute\*` so tool discovery and JSON Schema generation work across
 * all `mcp/sdk` revisions without making HTTP round-trips back to `aimcp/mcp`.
 */
class ToolRunner
{
    /**
     * Supported `#[McpTool]` attribute FQCNs across `mcp/sdk` revisions, plus `#[LocalTool]` for
     * tools that are available to AI Help only and never exposed on the `aimcp/mcp` endpoint.
     */
    const TOOL_ATTRIBUTES = array(
        'Mcp\\Capability\\Attribute\\McpTool',
        'Mcp\\Server\\Capability\\Attribute\\McpTool',
        ServerFactory::LOCAL_TOOL_ATTRIBUTE,
    );

    /** Supported `#[Schema]` attribute FQCNs across `mcp/sdk` revisions. */
    const SCHEMA_ATTRIBUTES = array(
        'Mcp\\Capability\\Attribute\\Schema',
        'Mcp\\Server\\Capability\\Attribute\\Schema',
    );

    /** @var array<string, array{name:string,description:string,schema:array<string,mixed>,class:string,method:string}>|null */
    private $tools = null;

    /** @var array<string, object> */
    private $instances = array();

    /** @var string[] Tool names hidden from discovery and blocked from execution. */
    private $excludedTools = array();

    /**
     * @param string[] $excludedTools Optional tool names to exclude (e.g. gated DB tools).
     */
    public function __construct(array $excludedTools = array())
    {
        $this->excludedTools = array_values(array_unique(array_map('strval', $excludedTools)));
    }

    /**
     * Discovers all `#[McpTool]` methods in `ServerFactory::TOOLS_DIR`.
     *
     * @return array<string, array{name:string,description:string,schema:array<string,mixed>,class:string,method:string}>
     */
    public function discover()
    {
        if ($this->tools !== null) {
            return $this->tools;
        }

        $discovered = array();

        foreach ((array)glob(__DIR__ . '/' . ServerFactory::TOOLS_DIR . '/*.php') as $file) {
            $class = $this->classFromFile($file);
            if ($class === null) {
                continue;
            }

            if (!class_exists($class)) {
                require_once $file;
            }

            if (!class_exists($class)) {
                continue;
            }

            $reflection = new \ReflectionClass($class);

            foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->isStatic() || $method->getDeclaringClass()->getName() !== $reflection->getName()) {
                    continue;
                }

                $toolAttr = $this->findAttribute($method->getAttributes(), self::TOOL_ATTRIBUTES);
                if ($toolAttr === null) {
                    continue;
                }

                $toolName = $this->extractToolName($toolAttr, $method);
                if (in_array($toolName, $this->excludedTools, true)) {
                    continue;
                }
                $description = $this->extractDocSummary($method);
                $schema = $this->buildInputSchema($method);

                $discovered[$toolName] = array(
                    'name' => $toolName,
                    'description' => $description,
                    'schema' => $schema,
                    'class' => $reflection->getName(),
                    'method' => $method->getName(),
                );
            }
        }

        $this->tools = $discovered;

        return $this->tools;
    }

    /**
     * Returns tool definitions formatted for OpenAI / OpenRouter Chat Completions `tools`.
     *
     * @return array<int, array<string, mixed>>
     */
    public function openAiTools()
    {
        $definitions = array();

        foreach ($this->discover() as $tool) {
            $definitions[] = array(
                'type' => 'function',
                'function' => array(
                    'name' => $tool['name'],
                    'description' => $tool['description'],
                    'parameters' => $tool['schema'],
                ),
            );
        }

        return $definitions;
    }

    /**
     * Returns tool definitions formatted for OpenAI / OpenRouter Responses API (`/v1/responses`) `tools`.
     *
     * @return array<int, array<string, mixed>>
     */
    public function openAiResponsesTools()
    {
        $definitions = array();

        foreach ($this->discover() as $tool) {
            $definitions[] = array(
                'type' => 'function',
                'name' => $tool['name'],
                'description' => $tool['description'],
                'parameters' => $tool['schema'],
            );
        }

        return $definitions;
    }

    /**
     * Returns tool definitions formatted for Anthropic Claude Messages API `tools`.
     *
     * @return array<int, array<string, mixed>>
     */
    public function anthropicTools()
    {
        $definitions = array();

        foreach ($this->discover() as $tool) {
            $definitions[] = array(
                'name' => $tool['name'],
                'description' => $tool['description'],
                'input_schema' => $tool['schema'],
            );
        }

        return $definitions;
    }

    /**
     * Executes a discovered MCP tool in-process.
     *
     * Never throws on user/tool errors — returns `['is_error' => true, 'result' => ['error' => ...]]`
     * so the LLM receives the diagnostic error and can recover or explain it.
     *
     * @param string               $name
     * @param array<string, mixed> $arguments
     *
     * @return array{is_error: bool, result: mixed}
     */
    public function call($name, array $arguments = array())
    {
        $tools = $this->discover();

        if (!isset($tools[$name])) {
            return array(
                'is_error' => true,
                'result' => array('error' => 'Unknown MCP tool: ' . $name),
            );
        }

        $meta = $tools[$name];

        try {
            ServerFactory::applyQueryTimeout(ServerFactory::MAX_QUERY_TIMEOUT_SECONDS);

            $class = $meta['class'];
            if (!isset($this->instances[$class])) {
                $this->instances[$class] = new $class();
            }
            $instance = $this->instances[$class];

            $reflection = new \ReflectionMethod($instance, $meta['method']);
            $preparedArgs = $this->bindArguments($reflection, $arguments);
            $result = $reflection->invokeArgs($instance, $preparedArgs);

            return array(
                'is_error' => false,
                'result' => $result,
            );
        } catch (ToolCallException $e) {
            return array(
                'is_error' => true,
                'result' => array('error' => $e->getMessage()),
            );
        } catch (\Throwable $e) {
            return array(
                'is_error' => true,
                'result' => array('error' => 'Tool execution failed: ' . $e->getMessage()),
            );
        }
    }

    /**
     * Builds a JSON Schema object describing the method's parameters.
     *
     * @param \ReflectionMethod $method
     *
     * @return array<string, mixed>
     */
    private function buildInputSchema(\ReflectionMethod $method)
    {
        $properties = array();
        $required = array();

        foreach ($method->getParameters() as $param) {
            $paramName = $param->getName();
            $prop = $this->parameterSchema($param);

            $schemaAttr = $this->findAttribute($param->getAttributes(), self::SCHEMA_ATTRIBUTES);
            if ($schemaAttr !== null) {
                $args = $this->safeAttributeArguments($schemaAttr);
                if (isset($args['description']) && is_string($args['description']) && $args['description'] !== '') {
                    $prop['description'] = $args['description'];
                }
                if (isset($args['enum']) && is_array($args['enum'])) {
                    $prop['enum'] = array_values($args['enum']);
                }
                if (isset($args['type']) && is_string($args['type']) && $args['type'] !== '') {
                    $prop['type'] = $args['type'];
                    if ($args['type'] === 'array') {
                        unset($prop['additionalProperties']);
                        $prop['items'] = isset($args['items']) && is_array($args['items'])
                            ? $args['items']
                            : array('type' => 'string');
                    }
                }
            }

            $properties[$paramName] = $prop;

            if (!$param->isOptional() && !$param->allowsNull()) {
                $required[] = $paramName;
            }
        }

        $schema = array(
            'type' => 'object',
            'properties' => empty($properties) ? new \stdClass() : $properties,
        );

        if (!empty($required)) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /**
     * Maps a PHP parameter type to a JSON Schema property definition.
     *
     * @param \ReflectionParameter $param
     *
     * @return array<string, mixed>
     */
    private function parameterSchema(\ReflectionParameter $param)
    {
        $type = $param->getType();

        if (!($type instanceof \ReflectionNamedType)) {
            return array('type' => 'string');
        }

        switch ($type->getName()) {
            case 'int':
                return array('type' => 'integer');
            case 'float':
                return array('type' => 'number');
            case 'bool':
                return array('type' => 'boolean');
            case 'array':
                return array(
                    'type' => 'object',
                    'additionalProperties' => true,
                );
            case 'string':
            default:
                return array('type' => 'string');
        }
    }

    /**
     * @param \ReflectionAttribute[] $attributes
     * @param string[]               $names
     *
     * @return \ReflectionAttribute|null
     */
    private function findAttribute(array $attributes, array $names)
    {
        foreach ($attributes as $attribute) {
            if (in_array($attribute->getName(), $names, true)) {
                return $attribute;
            }
        }
        return null;
    }

    /**
     * Extracts tool name from `#[McpTool(name: '...')]`, falling back to regex on source if
     * instantiating other attribute arguments (like `new ToolAnnotations(...)`) fails.
     *
     * @param \ReflectionAttribute $attribute
     * @param \ReflectionMethod    $method
     *
     * @return string
     */
    private function extractToolName(\ReflectionAttribute $attribute, \ReflectionMethod $method)
    {
        $args = $this->safeAttributeArguments($attribute);
        if (isset($args['name']) && is_string($args['name']) && $args['name'] !== '') {
            return $args['name'];
        }

        // Fallback: parse `#[McpTool(name: '...')]` directly from source lines above the method.
        $file = $method->getFileName();
        $startLine = $method->getStartLine();
        if ($file !== false && $startLine !== false && is_readable($file)) {
            $lines = file($file);
            if (is_array($lines)) {
                $slice = implode('', array_slice($lines, max(0, $startLine - 6), 6));
                if (preg_match('/#\[McpTool\([^]]*name:\s*[\'"]([^\'"]+)[\'"]/', $slice, $m)) {
                    return $m[1];
                }
            }
        }

        return $method->getName();
    }

    /**
     * @param \ReflectionAttribute $attribute
     *
     * @return array<string|int, mixed>
     */
    private function safeAttributeArguments(\ReflectionAttribute $attribute)
    {
        try {
            return $attribute->getArguments();
        } catch (\Throwable $e) {
            return array();
        }
    }

    /**
     * @param string $file
     *
     * @return string|null
     */
    private function classFromFile($file)
    {
        $source = (string)file_get_contents($file);

        if (!preg_match('/^\s*namespace\s+([^;{]+)[;{]/m', $source, $namespace) ||
            !preg_match('/^\s*(?:final\s+|abstract\s+)?class\s+(\w+)/m', $source, $class)) {
            return null;
        }

        return trim($namespace[1]) . '\\' . $class[1];
    }

    /**
     * @param \ReflectionMethod $method
     *
     * @return string
     */
    private function extractDocSummary(\ReflectionMethod $method)
    {
        $docblock = (string)$method->getDocComment();
        if ($docblock === '') {
            return '';
        }

        $summary = array();
        foreach (preg_split('/\R/', $docblock) as $line) {
            $line = trim((string)preg_replace('/^\s*\/?\*+\s?/', '', $line));
            if ($line === '') {
                if (empty($summary)) {
                    continue;
                }
                break;
            }
            if ($line[0] === '@') {
                break;
            }
            $summary[] = $line;
        }

        return trim((string)preg_replace('/\s+/', ' ', implode(' ', $summary)));
    }

    /**
     * Maps named LLM arguments to method parameters with safe scalar coercion.
     *
     * @param \ReflectionMethod    $method
     * @param array<string, mixed> $arguments
     *
     * @return array<int, mixed>
     */
    private function bindArguments(\ReflectionMethod $method, array $arguments)
    {
        $bound = array();

        foreach ($method->getParameters() as $param) {
            $paramName = $param->getName();

            if (array_key_exists($paramName, $arguments)) {
                $bound[] = $this->coerceValue($arguments[$paramName], $param);
            } elseif ($param->isDefaultValueAvailable()) {
                $bound[] = $param->getDefaultValue();
            } elseif ($param->allowsNull()) {
                $bound[] = null;
            } else {
                throw new ToolCallException('Missing required parameter `' . $paramName . '`.');
            }
        }

        return $bound;
    }

    /**
     * Coerces JSON-decoded values (e.g. "123" for an `int` parameter) to the declared PHP type.
     *
     * @param mixed                $value
     * @param \ReflectionParameter $param
     *
     * @return mixed
     */
    private function coerceValue($value, \ReflectionParameter $param)
    {
        if ($value === null) {
            if ($param->allowsNull()) {
                return null;
            }
            if ($param->isDefaultValueAvailable()) {
                return $param->getDefaultValue();
            }
        }

        $type = $param->getType();

        if (!($type instanceof \ReflectionNamedType)) {
            return $value;
        }

        switch ($type->getName()) {
            case 'int':
                if (is_int($value)) {
                    return $value;
                }
                if (is_numeric($value)) {
                    return (int)$value;
                }
                throw new ToolCallException('Parameter `' . $param->getName() . '` must be an integer.');

            case 'float':
                if (is_float($value) || is_int($value) || is_numeric($value)) {
                    return (float)$value;
                }
                throw new ToolCallException('Parameter `' . $param->getName() . '` must be a number.');

            case 'bool':
                if (is_bool($value)) {
                    return $value;
                }
                if (is_string($value)) {
                    $lower = strtolower(trim($value));
                    if (in_array($lower, array('true', '1', 'yes'), true)) {
                        return true;
                    }
                    if (in_array($lower, array('false', '0', 'no'), true)) {
                        return false;
                    }
                }
                return (bool)$value;

            case 'string':
                if (is_scalar($value)) {
                    return (string)$value;
                }
                return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            case 'array':
                if (is_array($value)) {
                    return $value;
                }
                if (is_string($value)) {
                    $decoded = json_decode($value, true);
                    if (is_array($decoded)) {
                        return $decoded;
                    }
                }
                throw new ToolCallException('Parameter `' . $param->getName() . '` must be an array/object.');

            default:
                return $value;
        }
    }
}
