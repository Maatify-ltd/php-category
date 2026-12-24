-- Give Category Content the collation-equivalent language identity already used
-- by Image Assignments and Content Fields. See schema/README.md.
-- The new key separates only values that the former key merged, so stored rows
-- cannot conflict. Replaying the file on an upgraded table is safe.
ALTER TABLE `maa_category_category_contents`
    MODIFY COLUMN `language_code_identity` VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS (
        COALESCE(SHA2(TRIM(TRAILING WEIGHT_STRING(_utf8mb4' ' COLLATE utf8mb4_unicode_ci) FROM WEIGHT_STRING(`language_code` COLLATE utf8mb4_unicode_ci)), 256), 'N')
    ) STORED COMMENT 'Collation-equivalent language identity; NULL is identified separately';
