export type BalanceRow = {
    partner_id: string;
    partner: string;
    organization_id: string;
    organization: string;
    ready: number;
    in_process: number;
    unpaid: number;
    held: number;
    later: number;
    paid_out: number;
    payable: number;
};

export type BalanceKey =
    | 'ready'
    | 'in_process'
    | 'unpaid'
    | 'held'
    | 'later'
    | 'paid_out'
    | 'payable';

export const sumOf = (rows: BalanceRow[], key: BalanceKey) =>
    rows.reduce((total, row) => total + row[key], 0);
