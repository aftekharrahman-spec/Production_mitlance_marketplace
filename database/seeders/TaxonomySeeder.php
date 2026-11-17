<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\CategoryPackageFeature;
use App\Models\GigMetadataAttribute;
use App\Models\GigMetadataOption;
use App\Models\PlatformSetting;
use App\Models\Skill;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Idempotent taxonomy seeder: 3-level Categories, Subcategory Metadata, Package Features & Skills.
 */
class TaxonomySeeder extends Seeder
{
    public function run(): void
    {
        PlatformSetting::query()->firstOrCreate(
            ['key' => 'gig_publish_rules'],
            ['value' => [
                'require_email' => true,
                'require_phone' => true,
                'require_kyc' => true,
                'require_tax' => true,
                'auto_approve_trusted_sellers' => false,
            ]],
        );

        $tree = [
            [
                'name' => 'Graphics & Design',
                'slug' => 'graphics-design',
                'icon' => 'palette',
                'description' => 'Logos, brand systems, UI/UX, social kits, and marketing visuals.',
                'skills' => ['Logo Design', 'Brand Identity', 'Figma', 'Adobe Illustrator', 'Photoshop', 'Social Media Design', 'Packaging Design'],
                'subcategories' => [
                    [
                        'name' => 'Logo & Brand Identity',
                        'slug' => 'logo-brand-identity',
                        'service_type_required' => true,
                        'services' => ['Minimalist Logo', '3D & Mascot Logo', 'Full Brand Style Guide'],
                        'metadata' => [
                            ['name' => 'Style', 'type' => 'single', 'required' => true, 'min' => 1, 'max' => 1, 'options' => ['Minimalist', 'Modern Geometric', 'Vintage', 'Luxury', 'Mascot', 'Typography']],
                            ['name' => 'File Format', 'type' => 'multi', 'required' => true, 'min' => 1, 'max' => 5, 'options' => ['AI', 'SVG', 'PNG', 'EPS', 'PDF', 'PSD']],
                        ],
                        'features' => [
                            ['key' => 'concepts', 'label' => 'Initial Concepts', 'type' => 'integer', 'max' => 10],
                            ['key' => 'source_file', 'label' => 'Vector / Source File', 'type' => 'boolean', 'max' => null],
                            ['key' => 'transparency', 'label' => 'Logo Transparency', 'type' => 'boolean', 'max' => null],
                            ['key' => 'brand_book', 'label' => 'Brand Style Guidelines', 'type' => 'boolean', 'max' => null],
                        ],
                    ],
                    [
                        'name' => 'Social Media Design',
                        'slug' => 'social-media-design',
                        'service_type_required' => false,
                        'services' => ['Instagram & LinkedIn Kits', 'YouTube Thumbnails', 'Ad Creatives'],
                        'metadata' => [
                            ['name' => 'Platform', 'type' => 'multi', 'required' => true, 'min' => 1, 'max' => 4, 'options' => ['Instagram', 'LinkedIn', 'YouTube', 'Facebook', 'TikTok', 'X / Twitter']],
                            ['name' => 'File Format', 'type' => 'multi', 'required' => true, 'min' => 1, 'max' => 4, 'options' => ['PNG', 'JPG', 'PSD', 'Figma', 'Canva']],
                        ],
                        'features' => [
                            ['key' => 'posts_count', 'label' => 'Custom Designs Included', 'type' => 'integer', 'max' => 50],
                            ['key' => 'source_file', 'label' => 'Editable Source File', 'type' => 'boolean', 'max' => null],
                            ['key' => 'stock_assets', 'label' => 'Licensed Stock Assets', 'type' => 'boolean', 'max' => null],
                        ],
                    ],
                    [
                        'name' => 'UI/UX & Product Design',
                        'slug' => 'ui-ux-product-design',
                        'service_type_required' => true,
                        'services' => ['SaaS Web App UI', 'Mobile App UI/UX', 'Design System & Prototype'],
                        'metadata' => [
                            ['name' => 'Design Tool', 'type' => 'single', 'required' => true, 'min' => 1, 'max' => 1, 'options' => ['Figma', 'Adobe XD', 'Sketch', 'Framer']],
                            ['name' => 'Device Target', 'type' => 'multi', 'required' => true, 'min' => 1, 'max' => 3, 'options' => ['Desktop Web', 'iOS', 'Android', 'Responsive']],
                        ],
                        'features' => [
                            ['key' => 'screens', 'label' => 'Pages / Screens', 'type' => 'integer', 'max' => 60],
                            ['key' => 'prototype', 'label' => 'Interactive Prototype', 'type' => 'boolean', 'max' => null],
                            ['key' => 'design_system', 'label' => 'Component Library', 'type' => 'boolean', 'max' => null],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Programming & Tech',
                'slug' => 'programming-tech',
                'icon' => 'code-2',
                'description' => 'Full-stack web apps, SaaS platforms, APIs, mobile apps, and cloud DevOps.',
                'skills' => ['Laravel', 'PHP', 'React', 'TypeScript', 'Next.js', 'Tailwind CSS', 'PostgreSQL', 'Stripe API', 'Docker'],
                'subcategories' => [
                    [
                        'name' => 'Web Application Development',
                        'slug' => 'web-application-development',
                        'service_type_required' => true,
                        'services' => ['Laravel + React SaaS', 'Custom E-Commerce / Marketplace', 'REST & GraphQL APIs'],
                        'metadata' => [
                            ['name' => 'Tech Stack', 'type' => 'multi', 'required' => true, 'min' => 1, 'max' => 5, 'options' => ['Laravel', 'React', 'Next.js', 'TypeScript', 'Node.js', 'Tailwind CSS', 'Vue']],
                            ['name' => 'Database', 'type' => 'single', 'required' => false, 'min' => 0, 'max' => 1, 'options' => ['MySQL', 'PostgreSQL', 'SQLite', 'MongoDB', 'Redis']],
                        ],
                        'features' => [
                            ['key' => 'pages', 'label' => 'Functional Pages / Modules', 'type' => 'integer', 'max' => 40],
                            ['key' => 'responsive', 'label' => 'Responsive Design', 'type' => 'boolean', 'max' => null],
                            ['key' => 'source_code', 'label' => 'Full Source Code', 'type' => 'boolean', 'max' => null],
                            ['key' => 'tests', 'label' => 'Automated Tests Included', 'type' => 'boolean', 'max' => null],
                        ],
                    ],
                    [
                        'name' => 'Mobile App Development',
                        'slug' => 'mobile-app-development',
                        'service_type_required' => false,
                        'services' => ['React Native / Expo', 'Flutter Cross-Platform', 'Native iOS / Android'],
                        'metadata' => [
                            ['name' => 'Platform', 'type' => 'multi', 'required' => true, 'min' => 1, 'max' => 2, 'options' => ['iOS', 'Android']],
                            ['name' => 'Framework', 'type' => 'single', 'required' => true, 'min' => 1, 'max' => 1, 'options' => ['React Native', 'Flutter', 'SwiftUI', 'Kotlin']],
                        ],
                        'features' => [
                            ['key' => 'screens', 'label' => 'App Screens', 'type' => 'integer', 'max' => 40],
                            ['key' => 'api_integration', 'label' => 'API Integration', 'type' => 'boolean', 'max' => null],
                            ['key' => 'store_submission', 'label' => 'App Store Submission', 'type' => 'boolean', 'max' => null],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'AI & Automation',
                'slug' => 'ai-automation',
                'icon' => 'bot',
                'description' => 'LLM agents, RAG pipelines, workflow automations, and custom integrations.',
                'skills' => ['AI Agents', 'OpenAI / Gemini API', 'LangChain', 'Python', 'n8n / Zapier', 'RAG Pipelines'],
                'subcategories' => [
                    [
                        'name' => 'AI Agents & Chatbots',
                        'slug' => 'ai-agents-chatbots',
                        'service_type_required' => false,
                        'services' => ['RAG Knowledge Assistant', 'CRM & Support AI Bot', 'Voice AI Agent'],
                        'metadata' => [
                            ['name' => 'Model Provider', 'type' => 'multi', 'required' => true, 'min' => 1, 'max' => 4, 'options' => ['Gemini', 'OpenAI', 'Claude', 'Open Source / Ollama']],
                            ['name' => 'Channel', 'type' => 'multi', 'required' => false, 'min' => 0, 'max' => 4, 'options' => ['Web Widget', 'WhatsApp', 'Slack', 'Discord']],
                        ],
                        'features' => [
                            ['key' => 'tools', 'label' => 'API / Tool Integrations', 'type' => 'integer', 'max' => 20],
                            ['key' => 'knowledge_base', 'label' => 'Custom Knowledge Base', 'type' => 'boolean', 'max' => null],
                            ['key' => 'source_code', 'label' => 'Deployment & Source Code', 'type' => 'boolean', 'max' => null],
                        ],
                    ],
                    [
                        'name' => 'Workflow Automation',
                        'slug' => 'workflow-automation',
                        'service_type_required' => false,
                        'services' => ['n8n & Make Pipelines', 'Webhook & ERP Sync'],
                        'metadata' => [
                            ['name' => 'Automation Tool', 'type' => 'single', 'required' => true, 'min' => 1, 'max' => 1, 'options' => ['n8n', 'Make', 'Zapier', 'Custom Python / Laravel']],
                        ],
                        'features' => [
                            ['key' => 'workflows', 'label' => 'Automated Scenarios', 'type' => 'integer', 'max' => 15],
                            ['key' => 'error_handling', 'label' => 'Retry & Alerting Setup', 'type' => 'boolean', 'max' => null],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Digital Marketing',
                'slug' => 'digital-marketing',
                'icon' => 'megaphone',
                'description' => 'Technical SEO, paid acquisition, conversion copywriting, and growth.',
                'skills' => ['Technical SEO', 'Google Ads', 'Meta Ads', 'Email Marketing', 'GA4 Analytics', 'Conversion Copywriting'],
                'subcategories' => [
                    [
                        'name' => 'Search Engine Optimization (SEO)',
                        'slug' => 'seo',
                        'service_type_required' => false,
                        'services' => ['Technical SEO Audit', 'On-Page & Schema Optimization', 'Link Strategy'],
                        'metadata' => [
                            ['name' => 'CMS / Stack', 'type' => 'multi', 'required' => true, 'min' => 1, 'max' => 4, 'options' => ['WordPress', 'Shopify', 'Webflow', 'Next.js / Laravel']],
                        ],
                        'features' => [
                            ['key' => 'keywords', 'label' => 'Keywords Researched', 'type' => 'integer', 'max' => 100],
                            ['key' => 'audit_report', 'label' => 'Detailed Audit Report', 'type' => 'boolean', 'max' => null],
                            ['key' => 'schema_markup', 'label' => 'Schema.org Setup', 'type' => 'boolean', 'max' => null],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Video & Animation',
                'slug' => 'video-animation',
                'icon' => 'video',
                'description' => 'Product explainers, SaaS demo reels, motion graphics, and short-form edits.',
                'skills' => ['After Effects', 'Premiere Pro', 'Motion Graphics', 'Lottie Animation', 'YouTube Editing'],
                'subcategories' => [
                    [
                        'name' => 'SaaS & Product Explainers',
                        'slug' => 'saas-product-explainers',
                        'service_type_required' => false,
                        'services' => ['UI Motion Demo Reel', '2D Explainer Video'],
                        'metadata' => [
                            ['name' => 'Resolution', 'type' => 'single', 'required' => true, 'min' => 1, 'max' => 1, 'options' => ['1080p HD', '4K UHD']],
                            ['name' => 'Aspect Ratio', 'type' => 'multi', 'required' => true, 'min' => 1, 'max' => 3, 'options' => ['16:9 Landscape', '9:16 Vertical', '1:1 Square']],
                        ],
                        'features' => [
                            ['key' => 'running_time_sec', 'label' => 'Running Time (Seconds)', 'type' => 'integer', 'max' => 300],
                            ['key' => 'voiceover', 'label' => 'Pro Voiceover Included', 'type' => 'boolean', 'max' => null],
                            ['key' => 'source_file', 'label' => 'Project Source Files', 'type' => 'boolean', 'max' => null],
                        ],
                    ],
                ],
            ],
        ];

        foreach ($tree as $catOrder => $catData) {
            $category = Category::query()->updateOrCreate(
                ['slug' => $catData['slug']],
                [
                    'parent_id' => null,
                    'level' => 1,
                    'name' => $catData['name'],
                    'icon' => $catData['icon'],
                    'description' => $catData['description'],
                    'is_active' => true,
                    'sort_order' => $catOrder,
                ],
            );

            foreach ($catData['skills'] as $skillName) {
                Skill::query()->updateOrCreate(
                    ['slug' => Str::slug($skillName)],
                    ['category_id' => $category->id, 'name' => $skillName, 'is_active' => true],
                );
            }

            foreach ($catData['subcategories'] as $subOrder => $subData) {
                $subcategory = Category::query()->updateOrCreate(
                    ['slug' => $subData['slug']],
                    [
                        'parent_id' => $category->id,
                        'level' => 2,
                        'name' => $subData['name'],
                        'service_type_required' => $subData['service_type_required'],
                        'is_active' => true,
                        'sort_order' => $subOrder,
                    ],
                );

                foreach ($subData['services'] as $srvOrder => $serviceName) {
                    Category::query()->updateOrCreate(
                        ['slug' => $subData['slug'].'-'.Str::slug($serviceName)],
                        [
                            'parent_id' => $subcategory->id,
                            'level' => 3,
                            'name' => $serviceName,
                            'is_active' => true,
                            'sort_order' => $srvOrder,
                        ],
                    );
                }

                foreach ($subData['metadata'] as $attrOrder => $attrData) {
                    $attribute = GigMetadataAttribute::query()->updateOrCreate(
                        ['category_id' => $subcategory->id, 'slug' => Str::slug($attrData['name'])],
                        [
                            'name' => $attrData['name'],
                            'selection_type' => $attrData['type'],
                            'is_required' => $attrData['required'],
                            'min_selections' => $attrData['min'],
                            'max_selections' => $attrData['max'],
                            'sort_order' => $attrOrder,
                        ],
                    );

                    foreach ($attrData['options'] as $optOrder => $optLabel) {
                        GigMetadataOption::query()->updateOrCreate(
                            ['attribute_id' => $attribute->id, 'slug' => Str::slug($optLabel)],
                            ['label' => $optLabel, 'sort_order' => $optOrder],
                        );
                    }
                }

                foreach ($subData['features'] as $featOrder => $featData) {
                    CategoryPackageFeature::query()->updateOrCreate(
                        ['category_id' => $subcategory->id, 'key' => $featData['key']],
                        [
                            'label' => $featData['label'],
                            'value_type' => $featData['type'],
                            'max_value' => $featData['max'],
                            'sort_order' => $featOrder,
                        ],
                    );
                }
            }
        }
    }
}
