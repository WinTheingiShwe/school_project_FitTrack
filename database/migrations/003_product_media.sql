-- Additive migration; existing products, IDs and meal history are preserved.
ALTER TABLE convenience_products ADD COLUMN IF NOT EXISTS image_url TEXT;
ALTER TABLE convenience_products ADD COLUMN IF NOT EXISTS source_url TEXT;
ALTER TABLE convenience_products ADD COLUMN IF NOT EXISTS retrieved_at DATE;
ALTER TABLE convenience_products ADD COLUMN IF NOT EXISTS serving_basis TEXT;
ALTER TABLE convenience_products ADD COLUMN IF NOT EXISTS availability_note TEXT;
CREATE UNIQUE INDEX IF NOT EXISTS convenience_products_store_source_idx
    ON convenience_products (store, source_url) WHERE source_url IS NOT NULL;
