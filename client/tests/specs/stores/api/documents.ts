import { DocumentSchema } from '@/stores/api/documents';
import data from '@fixtures/documents';

import type { ZodSafeParseSuccess } from 'zod';

describe('Documents Api', () => {
    it('has a valid schema', () => {
        data.default().forEach((datum: any) => {
            const result = DocumentSchema.safeParse(datum);
            expect(result.success).toBeTruthy();
            expect((result as ZodSafeParseSuccess<unknown>).data).toMatchSnapshot();
        });
    });
});
