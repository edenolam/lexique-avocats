ALTER TABLE lawyers ADD COLUMN status VARCHAR(30) NOT NULL DEFAULT 'draft';
ALTER TABLE lawyers ADD COLUMN created_at DATETIME;
ALTER TABLE lawyers ADD COLUMN updated_at DATETIME;

INSERT OR IGNORE INTO specialties (name, slug) VALUES
    ('Droit de la famille', 'droit-de-la-famille'),
    ('Droit pénal', 'droit-penal'),
    ('Droit du travail', 'droit-du-travail'),
    ('Droit des affaires', 'droit-des-affaires'),
    ('Droit immobilier', 'droit-immobilier'),
    ('Droit des étrangers', 'droit-des-etrangers'),
    ('Droit fiscal', 'droit-fiscal'),
    ('Droit public', 'droit-public');
