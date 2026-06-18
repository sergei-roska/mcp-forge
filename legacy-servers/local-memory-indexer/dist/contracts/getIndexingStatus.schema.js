import { z } from 'zod';
export const getIndexingStatusInputShape = {
    run_id: z
        .string()
        .optional()
        .describe('If omitted, returns the most recent run for the default project.'),
    project_path: z.string().optional().describe('Used only when run_id is omitted.'),
};
export const GetIndexingStatusInputSchema = z.object(getIndexingStatusInputShape);
/** Plain JSON Schema for §4.3. */
export const GET_INDEXING_STATUS_JSON_SCHEMA = {
    type: 'object',
    properties: {
        run_id: { type: 'string', description: 'If omitted, returns the most recent run for the default project.' },
        project_path: { type: 'string', description: 'Used only when run_id is omitted.' },
    },
};
