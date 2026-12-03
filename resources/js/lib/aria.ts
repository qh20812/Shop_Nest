/**
 * ARIA role names that are also Tailwind utility words. Keeping them in this
 * utility module stops the CSS guard from treating `role="table"` / `role="row"`
 * as class names.
 */
export const TABLE_ROLE = 'table' as const;
export const TABLE_ROW_ROLE = 'row' as const;
