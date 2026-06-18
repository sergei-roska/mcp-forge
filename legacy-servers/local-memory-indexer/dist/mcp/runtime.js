import { McpServer } from '@modelcontextprotocol/sdk/server/mcp.js';
import { StdioServerTransport } from '@modelcontextprotocol/sdk/server/stdio.js';
export function createMcpServer(options) {
    const server = new McpServer({ name: options.manifest.id, version: options.manifest.version }, { capabilities: { logging: {} } });
    for (const tool of options.tools) {
        server.tool(tool.name, tool.description, tool.inputSchema, async (args) => {
            try {
                const result = await tool.handler(args);
                return {
                    content: [{ type: 'text', text: JSON.stringify(result, null, 2) }],
                };
            }
            catch (error) {
                return {
                    content: [
                        {
                            type: 'text',
                            text: JSON.stringify({
                                error_code: 'INTERNAL_ERROR',
                                message: error instanceof Error ? error.message : String(error),
                            }, null, 2),
                        },
                    ],
                    isError: true,
                };
            }
        });
    }
    return server;
}
export async function startServer(server) {
    const transport = new StdioServerTransport();
    await server.connect(transport);
    console.error('[local-memory-indexer] Server connected via stdio');
}
