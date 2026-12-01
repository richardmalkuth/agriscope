import type { CodedRecord } from '@/types';

export type FeedbackCustomer = { id: number; name: string };
export type FeedbackRow = {
    id: number;
    customer: FeedbackCustomer;
    site: CodedRecord;
    created_at: string;
    responded_at: string | null;
};
