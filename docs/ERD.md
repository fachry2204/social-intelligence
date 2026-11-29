# ERD

```mermaid
erDiagram
  roles ||--o{ users : grants
  users ||--o{ social_connections : owns
  social_connections ||--o| oauth_tokens : encrypts
  users ||--o{ monitoring_projects : owns
  monitoring_projects ||--o{ monitoring_keywords : includes
  monitoring_projects ||--o{ monitoring_hashtags : tracks
  monitoring_projects ||--o{ monitoring_exclusions : excludes
  monitoring_projects ||--o{ social_posts : contains
  social_connections o|--o{ social_posts : supplies
  social_posts ||--o{ social_comments : receives
  social_comments ||--o{ social_replies : receives
  social_posts ||--o{ engagement_metrics : measures
  social_posts ||--o{ sentiment_analyses : polymorphic
  social_comments ||--o{ sentiment_analyses : polymorphic
  ai_model_versions ||--o{ sentiment_analyses : produces
  sentiment_analyses ||--o{ topic_analyses : classifies
  monitoring_projects ||--o{ account_metrics : measures
  monitoring_projects ||--o{ collection_jobs : schedules
  collection_jobs ||--o{ collection_logs : records
  monitoring_projects ||--o{ trending_keywords : compares
  monitoring_projects ||--o{ trending_hashtags : compares
  monitoring_projects ||--o{ alerts : raises
  monitoring_projects ||--o{ generated_reports : summarizes
  users ||--o{ generated_reports : requests
  users o|--o{ audit_logs : acts
  users ||--o{ personal_access_tokens : authenticates

  users {
    bigint id PK
    bigint role_id FK
    string email UK
    string password
    int retention_days
  }
  monitoring_projects {
    bigint id PK
    bigint user_id FK
    string name
    json platforms
    date starts_at
    date ends_at
    string status
    boolean is_demo
  }
  social_posts {
    bigint id PK
    bigint monitoring_project_id FK
    string platform
    string external_id
    text text
    json hashtags
    bigint engagement "nullable"
    string availability_status
    datetime published_at
    datetime collected_at
    boolean is_demo
  }
  sentiment_analyses {
    bigint id PK
    bigint analyzable_id "polymorphic"
    string analyzable_type
    bigint ai_model_version_id FK
    string sentiment
    decimal confidence
    string emotion
    string topic
    json keywords
    datetime analyzed_at
  }
```

Constraint deduplikasi postingan adalah (monitoring_project_id, platform, external_id), sehingga satu sumber dapat relevan pada beberapa proyek. Komentar unik berdasarkan (social_post_id, external_id); replies berdasarkan (social_comment_id, external_id). Koneksi unik per pengguna/platform/platform_user_id. Token satu per koneksi. Analisis unik per target dan model version.

Indeks utama mendukung user/status proyek, project/platform/published_at postingan, username, tanggal komentar, sentiment, token expiry, serta periode tren. Nilai engagement null berarti tidak tersedia. Tabel cache, cache_locks, jobs, job_batches, failed_jobs, sessions, password_reset_tokens dan migrations adalah infrastruktur Laravel.

Relasi sentiment polymorphic tidak memiliki FK SQL ke beberapa tabel. Retensi menghapus analisis anak secara transaksional sebelum SQL cascade konten. Workflow penghapusan tambahan pada fase selanjutnya wajib menggunakan pola yang sama, bukan bulk delete sembarang. Penghapusan model version diblokir selama masih dipakai analisis.
