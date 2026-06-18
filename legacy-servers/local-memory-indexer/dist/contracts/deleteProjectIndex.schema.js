import { z } from 'zod';
export const deleteProjectIndexInputShape = {
    project_path: z.string().describe('Absolute path to the project to delete the index for.'),
};
export const DeleteProjectIndexInputSchema = z.object(deleteProjectIndexInputShape);
export const DELETE_PROJECT_INDEX_JSON_SCHEMA = {
    type: 'object',
    required: ['project_path'],
    properties: {
        project_path: { type: 'string' },
    },
};
