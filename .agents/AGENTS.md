# Project Rules & Information Source

When a user defines a goal or starts a task in this workspace (such as building or refactoring Drupal MCP servers, running tests, or auditing code), you must prioritize the following project-specific reference files for context and instructions:

1. **Architecture & Scope**: Refer to [drupal_tools.md](file:///home/sr/Projects/Workspace/mcp-forge/drupal_tools.md) for the division of servers and overall architectural constraints.
2. **Authoritative Tool List**: Refer to [TOOLS_MANIFEST.md](file:///home/sr/Projects/Workspace/mcp-forge/TOOLS_MANIFEST.md) to know exactly which tools to implement on which server, their execution models, and schema requirements. Do not invent new tools or change their mappings.
3. **Server Build Guide**: Copy and follow [RUNBOOK_TEMPLATE.md](file:///home/sr/Projects/Workspace/mcp-forge/RUNBOOK_TEMPLATE.md) (saved as `RUNBOOK.md` in the target server directory) as a step-by-step build algorithm for implementing any server. Do not deviate from this algorithm.
4. **Reference Implementation**: Look at [legacy-servers/](file:///home/sr/Projects/Workspace/mcp-forge/legacy-servers) for reference code from the legacy TypeScript implementations, but do not modify them.

Always keep technical work, comments, and rules in English (avoid Russian/Cyrillic in project files).
