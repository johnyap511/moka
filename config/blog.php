<?php

/*
|--------------------------------------------------------------------------
| Blog posts
|--------------------------------------------------------------------------
|
| The blog is deliberately file-based: each post is a Blade view under
| resources/views/blog/posts, and this file is the index of them. Both
| BlogController and SitemapController read from here, so adding a post means
| adding a Blade view and one entry below — no migration, no admin screen.
|
| 'slug'        URL segment; the post lives at /blog/{slug}
| 'view'        Blade view under blog.posts
| 'title'       <title> and og:title
| 'heading'     the on-page <h1>, usually shorter than the title
| 'description' meta description and the excerpt on the index
| 'published'   ISO date, used for sorting, display and article:published_time
| 'updated'     ISO date, used for sitemap <lastmod>
| 'image'       card and social image, relative to public/ (a 1600px project photo; the card uses its -thumb.webp)
| 'topic'       Hosting, Renovation or Regulations; drives the filter chips on the index
| 'read_time'   rough minutes, shown on the index
|
*/

return [

    'posts' => [

        [
            'slug'        => 'malaysia-q3-2026-property-market-owner-guide',
            'view'        => 'malaysia-q3-2026-property-market-owner-guide',
            'title'       => 'Q3 2026 Property Data: What It Means for Owners | MOKA',
            'heading'     => 'Malaysia\'s Q3 2026 property numbers: what they mean if you\'re not selling',
            'description' => "NAPIC's Q3 2026 report: 0.7% growth led by affordable homes, as Bank Negara holds rates at 2.75%. What it means if you're holding a unit, not selling.",
            'published'   => '2026-11-30',
            'updated'     => '2026-11-30',
            'image'       => 'new-theme23/images/projects/the-valley/8.jpg',
            'figures'     => [
                ['new-theme23/images/blog/calendar-screen.jpg', "Q3's numbers move the headline index, not necessarily your unit's value"],
                ['new-theme23/images/projects/curvo/1.jpg', 'A MOKA-managed unit at Curvo'],
            ],
            'topic'       => 'Hosting',
            'read_time'   => 6,
            'cta_heading' => 'Not sure what your unit is actually worth holding onto?',
            'cta_body'    => 'Tell us the building and unit type and we will give you occupancy and rate data instead of a national index.',
            'cta_label'   => 'Get a free estimate',
            'cta_url'     => '/get/estimate',
        ],

        [
            'slug'        => 'short-stay-news-malaysia-sea-30-november-2026',
            'view'        => 'short-stay-news-malaysia-sea-30-november-2026',
            'title'       => 'Short-Stay News Malaysia & SEA: 30 Nov 2026 | MOKA',
            'heading'     => 'Short-stay news, Malaysia and Southeast Asia: week of 30 November 2026',
            'description' => "Bank Negara holds its rate at 2.75%, Penang widens its heritage-zone stay rules, Q3 property data confirms the overhang, Melaka targets 19 million visitors.",
            'published'   => '2026-11-30',
            'updated'     => '2026-11-30',
            'image'       => 'new-theme23/images/blog/kk-beach-sunset.jpg',
            'figures'     => [
                ['new-theme23/images/blog/nasi-lemak.jpg', "Shopping and food draw more than a third of Melaka's domestic visitors"],
                ['new-theme23/images/projects/skyawani-4/8.jpg', 'A MOKA-managed unit at Sky Awani 4'],
            ],
            'topic'       => 'News',
            'read_time'   => 5,
            'cta_heading' => 'Want this read for your building?',
            'cta_body'    => 'Tell us where your unit is and we will say which of these stories applies and what to do about it.',
            'cta_label'   => 'Get a free estimate',
            'cta_url'     => '/get/estimate',
        ],

        [
            'slug'        => 'penang-short-stay-fee-changes-2027',
            'view'        => 'penang-short-stay-fee-changes-2027',
            'title'       => 'Penang\'s 2027 Short-Stay Fee Changes Explained | MOKA',
            'heading'     => 'Penang halves its short-stay licence fee for 2027 — what the amendment means for owners',
            'description' => "Penang's short-stay by-law amendments take effect 1 Jan 2027: the annual fee is halved to RM500 and the flat TIP fee becomes a tiered scale by room count.",
            'published'   => '2026-11-15',
            'updated'     => '2026-11-15',
            'image'       => 'new-theme23/images/projects/skyawani-4/4.jpg',
            'figures'     => [
                ['new-theme23/images/projects/skyawani-4/5.jpg', 'Innspace interior at Sky Awani 4'],
                ['new-theme23/images/projects/skyawani-4/7.jpg', 'A MOKA-managed unit at Sky Awani 4'],
            ],
            'topic'       => 'Regulations',
            'read_time'   => 6,
            'cta_heading' => 'Own a short-stay unit?',
            'cta_body'    => 'We track every rule and fee change for the owners we manage, so you do not have to.',
            'cta_label'   => 'Talk to us',
            'cta_url'     => '/contact',
        ],

        [
            'slug'        => 'short-stay-news-malaysia-sea-2-november-2026',
            'view'        => 'short-stay-news-malaysia-sea-2-november-2026',
            'title'       => 'Short-Stay News Malaysia & SEA: 2 Nov 2026 | MOKA',
            'heading'     => 'Short-stay news, Malaysia and Southeast Asia: week of 2 November 2026',
            'description' => "KPKT's guideline heads to Cabinet, Malaysia logs 32.2 million arrivals to September, Penang's licence deadline has passed, and a sold-out KL weekend.",
            'published'   => '2026-11-02',
            'updated'     => '2026-11-06',
            'image'       => 'new-theme23/images/blog/jb-city-traffic.jpg',
            'figures'     => [
                ['new-theme23/images/blog/singapore-supertrees.jpg', "Southeast Asia's short-stay rules are moving at different speeds this quarter"],
                ['new-theme23/images/projects/curvo/6.jpg', 'A MOKA-managed unit at Curvo'],
            ],
            'topic'       => 'News',
            'read_time'   => 5,
            'cta_heading' => 'Want this read for your building?',
            'cta_body'    => 'Tell us where your unit is and we will say which of these stories applies and what to do about it.',
            'cta_label'   => 'Get a free estimate',
            'cta_url'     => '/get/estimate',
        ],

        [
            'slug'        => 'budget-2027-what-short-stay-owners-need-to-know',
            'view'        => 'budget-2027-what-short-stay-owners-need-to-know',
            'title'       => 'Budget 2027: What Short-Stay Owners Need to Know | MOKA',
            'heading'     => 'Budget 2027: what it means if you run a short-stay unit',
            'description' => 'Budget 2027 raises Langkawi and Labuan duty-free to RM10,000, extends stamp duty relief for first-time buyers to 2030, and adds a RM20 billion guarantee scheme.',
            'published'   => '2026-10-12',
            'updated'     => '2026-11-06',
            'image'       => 'new-theme23/images/projects/skyawani-5/5.jpg',
            'figures'     => [
                ['new-theme23/images/projects/skyawani-5/6.jpg', 'A MOKA-managed unit at Sky Awani 5'],
                ['new-theme23/images/projects/skyvogue/2.jpg', 'Innspace interior at SkyVogue'],
            ],
            'topic'       => 'Regulations',
            'read_time'   => 6,
            'cta_heading' => 'Buying your first short-stay unit?',
            'cta_body'    => "Send us your target unit and timeline and we'll help you weigh Budget 2027's stamp duty window against your purchase plans.",
            'cta_label'   => 'Get a free estimate',
            'cta_url'     => '/get/estimate',
        ],

        [
            'slug'        => 'malaysia-condo-overhang-2026-owner-guide',
            'view'        => 'malaysia-condo-overhang-2026-owner-guide',
            'title'       => 'Malaysia\'s Condo Overhang: What It Means for Owners | MOKA',
            'heading'     => 'Malaysia\'s unsold-condo overhang, and what it means if you\'re not selling',
            'description' => 'Rehda\'s 1H 2026 survey found 59% of developers hold unsold units. What the overhang means for owners deciding whether to sell, hold or convert to short-stay.',
            'published'   => '2026-09-28',
            'updated'     => '2026-11-06',
            'image'       => 'new-theme23/images/blog/kl-aerial-buildings.jpg',
            'figures'     => [
                ['new-theme23/images/projects/skyawani-5/4.jpg', 'A MOKA-managed unit at Sky Awani 5'],
                ['new-theme23/images/projects/curvo/4.jpg', 'Innspace interior at Curvo'],
            ],
            'topic'       => 'Hosting',
            'read_time'   => 6,
            'cta_heading' => 'Sitting on an empty or newly-handed-over unit?',
            'cta_body'    => 'Tell us the building and layout and we will give you a straight answer on whether short-stay makes sense for it.',
            'cta_label'   => 'Get a free estimate',
            'cta_url'     => '/get/estimate',
        ],

        [
            'slug'        => 'southeast-asia-haze-2026-short-stay-hosting-guide',
            'view'        => 'southeast-asia-haze-2026-short-stay-hosting-guide',
            'title'       => 'Haze 2026: A Short-Stay Hosting Guide | MOKA',
            'heading'     => 'What Southeast Asia’s haze means for your short-stay guests',
            'description' => 'Haze from Indonesia’s fires pushed over 30 Malaysian areas into unhealthy air in September. What the readings mean and what to change at your unit.',
            'published'   => '2026-09-21',
            'updated'     => '2026-11-06',
            'image'       => 'new-theme23/images/blog/villa-pool.jpg',
            'figures'     => [
                ['new-theme23/images/projects/skyawani-5/3.jpg', 'A MOKA-managed unit at Sky Awani 5'],
                ['new-theme23/images/projects/skyvogue/6.jpg', 'Innspace interior at SkyVogue'],
            ],
            'topic'       => 'Hosting',
            'read_time'   => 6,
            'cta_heading' => 'Want your units watched through haze season?',
            'cta_body'    => 'We check the API for every managed unit daily and message affected guests before they have to ask.',
            'cta_label'   => 'Get a free estimate',
            'cta_url'     => '/get/estimate',
        ],

        [
            'slug'        => 'muslim-friendly-hosting-malaysia-short-stay-guide',
            'view'        => 'muslim-friendly-hosting-malaysia-short-stay-guide',
            'title'       => 'Hosting Muslim-Friendly Guests in Malaysia | MOKA',
            'heading'     => 'Hosting Muslim-friendly guests: what Malaysia\'s No. 1 ranking means for your listing',
            'description' => 'Malaysia keeps its Global Muslim Travel Index No. 1 ranking for an 11th year. A practical guide to hosting Muslim-friendly guests in your short-stay unit.',
            'published'   => '2026-09-15',
            'updated'     => '2026-11-06',
            'image'       => 'new-theme23/images/projects/skyawani-5/3.jpg',
            'figures'     => [
                ['new-theme23/images/blog/mount-kinabalu.jpg', 'Malaysia has topped the Global Muslim Travel Index for eleven years running'],
                ['new-theme23/images/projects/curvo/2.jpg', 'Innspace interior at Curvo'],
            ],
            'topic'       => 'Hosting',
            'read_time'   => 5,
            'cta_heading' => 'Want your listing ready for this segment?',
            'cta_body'    => 'We can walk through your unit and suggest low-cost additions that matter to Muslim-friendly travellers.',
            'cta_label'   => 'Get a free estimate',
            'cta_url'     => '/get/estimate',
        ],

        [
            'slug'        => 'maxim-risen-property-management-cheras',
            'view'        => 'maxim-risen-property-management-cheras',
            'title'       => 'Maxim Risen Property Management & Airbnb Operator Cheras | MOKA',
            'heading'     => 'Getting your Maxim Risen keys? Choose a property management team already operating next door',
            'description' => 'Getting your Maxim Risen keys? MOKA manages around 100 units at nearby EkoCheras with an established Cheras team, renovation support and a ready show unit to view.',
            'published'   => '2026-10-08',
            'updated'     => '2026-10-08',
            'image'       => 'new-theme23/images/projects/the-valley/3.jpg',
            'figures'     => [
                ['new-theme23/images/projects/the-valley/4.jpg', 'A MOKA-managed unit: the standard a Maxim Risen unit is fitted to'],
                ['new-theme23/images/projects/skyawani-5/2.jpg', 'Innspace interior at Sky Awani 5'],
            ],
            'topic'       => 'Hosting',
            'read_time'   => 7,
            'cta_heading' => 'Just got your Maxim Risen keys? Talk to us',
            'cta_body'    => 'Send us your unit type, floor plan and renovation status. We reply with the next step and a time to view the EkoCheras show unit.',
            'cta_label'   => 'Send us your Maxim Risen floor plan',
            'cta_url'     => '/get/estimate',
        ],

        [
            'slug'        => 'property-management-cheras-ekocheras-operator',
            'view'        => 'property-management-cheras-ekocheras-operator',
            'title'       => 'Property Management in Cheras: Why Next Door Matters | MOKA',
            'heading'     => 'Property management in Cheras: why the operator across the road fills your unit faster',
            'description' => 'Choosing an Airbnb or rental operator in Cheras? MOKA has run units at EkoCheras since 2019, with an on-site team, repeat guests and a show unit you can view.',
            'published'   => '2026-10-09',
            'updated'     => '2026-10-09',
            'image'       => 'new-theme23/images/projects/curvo/2.jpg',
            'figures'     => [
                ['new-theme23/images/projects/curvo/3.jpg', 'A MOKA-managed unit at Curvo'],
                ['new-theme23/images/projects/skyvogue/1.jpg', 'Innspace interior at SkyVogue'],
            ],
            'topic'       => 'Hosting',
            'read_time'   => 6,
            'cta_heading' => 'Speak to our Cheras management team',
            'cta_body'    => 'Tell us your building and unit type. We will say what the unit can do and arrange a show unit viewing at EkoCheras.',
            'cta_label'   => 'Arrange an EkoCheras show unit viewing',
            'cta_url'     => '/get/estimate',
        ],

        [
            'slug'        => 'maxim-risen-renovation-furnishing-rental',
            'view'        => 'maxim-risen-renovation-furnishing-rental',
            'title'       => 'Renovating a Maxim Risen Unit for Rental | MOKA',
            'heading'     => 'Renovating and furnishing a Maxim Risen unit for rental: plan it before the first quote',
            'description' => 'A rental fit-out for a 523 to 819 sq ft Maxim Risen unit: what to build in, where to spend, the timeline from keys to first guest, and the show unit to see first.',
            'published'   => '2026-10-10',
            'updated'     => '2026-10-10',
            'image'       => 'new-theme23/images/projects/skyvogue/6.jpg',
            'figures'     => [
                ['new-theme23/images/projects/curvo/4.jpg', 'Built-in joinery in an Innspace fit-out at Curvo'],
                ['new-theme23/images/projects/skyawani-5/3.jpg', 'Innspace interior at Sky Awani 5'],
            ],
            'topic'       => 'Renovation',
            'read_time'   => 6,
            'cta_heading' => 'Get your Maxim Risen unit rental-ready',
            'cta_body'    => 'Send us the floor plan and we will price a rental-oriented fit-out and furniture list before any contractor starts.',
            'cta_label'   => 'Send us your Maxim Risen floor plan',
            'cta_url'     => '/get/estimate',
        ],

        [
            'slug'        => 'maxim-risen-owners-questions-before-appointing-operator',
            'view'        => 'maxim-risen-owners-questions-before-appointing-operator',
            'title'       => 'Maxim Risen Owners: 10 Questions Before You Appoint | MOKA',
            'heading'     => 'Maxim Risen owners: ten questions to ask before appointing a property operator',
            'description' => 'Straight answers for Maxim Risen owners collecting keys: short stay or monthly, renovate first or appoint first, who fixes problems, and what you should see before signing.',
            'published'   => '2026-10-11',
            'updated'     => '2026-10-11',
            'image'       => 'new-theme23/images/projects/the-valley/6.jpg',
            'figures'     => [
                ['new-theme23/images/projects/skyawani-5/4.jpg', 'A MOKA-managed unit at Sky Awani 5'],
                ['new-theme23/images/projects/curvo/5.jpg', 'Innspace interior at Curvo'],
            ],
            'faq'         => [
                ['Is Maxim Risen suitable for short stay?', 'Its 523 to 819 sq ft layouts, the MRT three minutes away and two malls within a ten-minute walk suit short-stay guests in this corridor; day-to-day operation depends on the building house rules, which an operator already working with Cheras building managements knows how to work within.'],
                ['Should I appoint an operator before or after renovation?', 'Before. The rental strategy decides the furnishing, bed count, storage and appliances; an operator brought in afterwards inherits decisions that are expensive to undo.'],
                ['How is MOKA different from an operator new to Cheras?', 'MOKA has operated around EkoCheras since 2019, has a management office there and runs about 100 units, so housekeeping, maintenance and a guest base already exist ten minutes from Maxim Risen.'],
                ['Can I see a unit before I decide?', 'Yes. A furnished MOKA show unit at EkoCheras can be viewed by appointment, and you can meet the team that would run your unit.'],
                ['Who does the renovation and furnishing?', 'Innspace, MOKA\'s renovation business, a SkyWorld Solution+ panel renovator with projects involving SkyWorld, Sunsuria and Eng Han: a rental-oriented fit-out, not furniture placed in an empty unit.'],
                ['Is it Airbnb only?', 'No. Airbnb, Booking.com, Agoda, direct bookings from returning guests, monthly and corporate tenants are all used depending on the building rules and the month.'],
                ['How do I know what my unit earned?', 'A monthly owner statement lists every booking, charge and deduction and can be checked against the platform payouts.'],
                ['What happens in a quiet month?', 'Pricing moves with demand, repeat guests are offered the unit, and a monthly tenant can be placed rather than leaving the unit empty.'],
                ['Who handles problems in the unit?', 'The EkoCheras team, in person; a fault reported at night is attended that night.'],
                ['What do I need to send to get started?', 'Your unit type, floor plan and renovation status; MOKA replies with the next step and a time to view the show unit.'],
            ],
            'topic'       => 'Hosting',
            'read_time'   => 5,
            'cta_heading' => 'Let us manage your Maxim Risen unit',
            'cta_body'    => 'Send your unit type, floor plan and renovation status, and visit the EkoCheras show unit before you decide.',
            'cta_label'   => 'Arrange an EkoCheras show unit viewing',
            'cta_url'     => '/get/estimate',
        ],

        [
            'slug'        => 'short-stay-news-malaysia-sea-16-september-2026',
            'view'        => 'short-stay-news-malaysia-sea-16-september-2026',
            'title'       => 'Short-Stay News Malaysia & SEA: 16 Sep 2026 | MOKA',
            'heading'     => 'Short-stay news, Malaysia and Southeast Asia: week of 16 September 2026',
            'description' => 'Singapore arrivals up 4.39%, F1 back at Sepang on 2 to 4 October, Penang licences due 1 November, Selangor’s 180-night cap still a proposal. What it means for you.',
            'published'   => '2026-09-16',
            'updated'     => '2026-09-16',
            'image'       => 'new-theme23/images/blog/kl-skyline-night.jpg',
            'figures'     => [
                ['new-theme23/images/blog/singapore-marina-bay.jpg', 'Singapore remains Malaysia’s largest source of visitors'],
                ['new-theme23/images/blog/johor-bahru-sign.jpg', 'Johor Bahru, a year ahead of the RTS Link'],
            ],
            'topic'       => 'News',
            'read_time'   => 5,
            'cta_heading' => 'Want this read for your building?',
            'cta_body'    => 'Tell us where your unit is and we will say which of these stories applies and what to do about it.',
            'cta_label'   => 'Get a free estimate',
            'cta_url'     => '/get/estimate',
        ],

        [
            'slug'        => 'f1-sepang-2026-short-stay-pricing-guide',
            'view'        => 'f1-sepang-2026-short-stay-pricing-guide',
            'title'       => 'F1 at Sepang 2026: Pricing Guide for KL Owners | MOKA',
            'heading'     => 'F1 is back at Sepang: a pricing plan for short-stay owners in KL',
            'description' => 'Sepang hosts Formula 1 on 2 to 4 October 2026 and hotel bookings near the circuit are up 1,600%. A six-step plan to price your KL or KLIA unit for the weekend.',
            'published'   => '2026-09-16',
            'updated'     => '2026-09-16',
            'image'       => 'new-theme23/images/blog/race-track.jpg',
            'figures'     => [
                ['new-theme23/images/blog/pit-crew.jpg', 'Race weekends bring three nights of demand, not one'],
                ['new-theme23/images/blog/airport-travellers.jpg', 'Most race visitors arrive through KLIA, next to the circuit'],
            ],
            'topic'       => 'News',
            'read_time'   => 5,
            'cta_heading' => 'Want your unit priced for race weekend?',
            'cta_body'    => 'We set minimum stays and rate steps for every event weekend and report what each unit earned against its normal rate.',
            'cta_label'   => 'Get a free estimate',
            'cta_url'     => '/get/estimate',
        ],

        [
            'slug'        => 'moka-joins-mystra-malaysia-short-term-rental-association',
            'view'        => 'moka-joins-mystra-malaysia-short-term-rental-association',
            'title'       => 'MOKA Joins the MySTRA Community | MOKA',
            'heading'     => 'MOKA joins the Malaysia Short-Term Rental Association community',
            'description' => 'MOKA is now part of MySTRA, the Malaysia Short-Term Rental Association: what it is, why we joined as the national rules are written, and what owners gain.',
            'published'   => '2026-09-16',
            'updated'     => '2026-09-16',
            'image'       => 'new-theme23/images/blog/conference-hall.jpg',
            'figures'     => [
                ['new-theme23/images/projects/skyawani-5/1.jpg', 'A MOKA-managed unit at Sky Awani 5'],
                ['new-theme23/images/projects/curvo/1.jpg', 'Innspace interior at Curvo'],
            ],
            'topic'       => 'Community',
            'read_time'   => 3,
            'cta_heading' => 'Developer, agent or building manager?',
            'cta_body'    => 'Talk to us about how the coming short-stay rules affect your building or your clients’ units.',
            'cta_label'   => 'Contact us',
            'cta_url'     => '/contact',
        ],

        [
            'slug'        => 'skyworld-solution-plus-early-bird-renovate-before-vp',
            'view'        => 'skyworld-solution-plus-early-bird-renovate-before-vp',
            'title'       => 'Solution+ Early Bird: Renovate Before VP | MOKA',
            'heading'     => 'Solution+ Early Bird: renovated before VP, ready to move in on handover day',
            'description' => 'How SkyWorld’s Solution+ Early Bird event worked, why renovating before vacant possession saves owners months of empty instalments, and how MOKA’s custom interior design fits inside the developer’s pre-VP schedule.',
            'published'   => '2026-09-09',
            'updated'     => '2026-09-09',
            'image'       => 'new-theme23/images/projects/the-valley/1.jpg',
            'figures'     => [
                ['new-theme23/images/projects/skyvogue/2.jpg', 'Living room by Innspace at SkyVogue'],
                ['new-theme23/images/projects/the-valley/7.jpg', 'Kitchen by Innspace at The Valley'],
            ],
            'topic'       => 'Renovation',
            'read_time'   => 6,
            'cta_heading' => 'Collecting keys from SkyWorld soon?',
            'cta_body'    => 'Send us your unit number and floor plan and we will tell you what can be finished before your VP date.',
            'cta_label'   => 'Speak to our designers',
            'cta_url'     => '/contact',
        ],

        [
            'slug'        => 'penang-short-term-rental-rules-2026',
            'view'        => 'penang-short-term-rental-rules-2026',
            'title'       => 'Penang Short-Term Rental Rules 2026 Explained | MOKA',
            'heading'     => 'Penang’s new short-term rental by-laws: what owners need to know',
            'description' => 'Penang’s Private Short-term Accommodation By-Laws 2026 explained: which properties can be licensed on the island and the mainland, the 75% building consent, fees from RM1,000 a year, and the 1 November 2026 deadline.',
            'published'   => '2026-09-09',
            'updated'     => '2026-09-09',
            'image'       => 'new-theme23/images/blog/penang-colonial-dusk.jpg',
            'figures'     => [
                ['new-theme23/images/blog/penang-rickshaw-street.jpg', 'George Town, Penang'],
                ['new-theme23/images/projects/skyvogue/5.jpg', 'Innspace interior at SkyVogue'],
            ],
            'topic'       => 'Regulations',
            'read_time'   => 7,
            'cta_heading' => 'Own a short-stay unit?',
            'cta_body'    => 'We track every rule and fee change for the owners we manage, so you do not have to.',
            'cta_label'   => 'Talk to us',
            'cta_url'     => '/contact',
        ],

        [
            'slug'        => 'working-with-building-management-and-authorities',
            'view'        => 'working-with-building-management-and-authorities',
            'title'       => 'Working With Your JMB and the Council as a Host | MOKA',
            'heading'     => 'How to keep your JMB, your guards and the council on your side',
            'description' => 'The building decides whether you can host. A practical guide for Malaysian short-stay hosts on consent, guest registration, house rules, licensing and the daily habits that keep a JMB or MC happy.',
            'published'   => '2026-09-09',
            'updated'     => '2026-09-09',
            'image'       => 'new-theme23/images/blog/meeting-table.jpg',
            'figures'     => [
                ['new-theme23/images/blog/city-lights-night.jpg', 'High-rise living in Kuala Lumpur'],
                ['new-theme23/images/projects/the-valley/5.jpg', 'A MOKA-managed unit at The Valley'],
            ],
            'topic'       => 'Regulations',
            'read_time'   => 7,
        ],

        [
            'slug'        => 'airbnb-management-kuala-lumpur-owner-guide',
            'view'        => 'airbnb-management-kuala-lumpur-owner-guide',
            'title'       => 'Airbnb Management in Kuala Lumpur: A Property Owner’s Guide | MOKA',
            'heading'     => 'Airbnb management in Kuala Lumpur: what owners should expect',
            'description' => 'What a short-stay management company actually does for a KL condo, how fees are usually structured, and the questions to ask before you hand over your keys.',
            'published'   => '2026-09-01',
            'updated'     => '2026-09-01',
            'image'       => 'new-theme23/images/blog/petronas-towers.jpg',
            'figures'     => [
                ['new-theme23/images/projects/the-valley/2.jpg', 'A MOKA-managed unit at The Valley'],
                ['new-theme23/images/blog/kl-aerial-buildings.jpg', 'Kuala Lumpur from above'],
            ],
            'topic'       => 'Hosting',
            'read_time'   => 7,
        ],

        [
            'slug'        => 'skyworld-solution-plus-home-renovation',
            'view'        => 'skyworld-solution-plus-home-renovation',
            'title'       => 'Renovating Your SkyWorld Home with Solution+ | MOKA Interior Design',
            'heading'     => 'Renovating your SkyWorld home, from handover to move-in',
            'description' => 'MOKA is a listed renovation partner on SkyWorld’s Solution+ marketplace. Eight years of renovation experience, custom design and full interior design services — plus how MyDeco financing works.',
            'published'   => '2026-09-01',
            'updated'     => '2026-09-01',
            'image'       => 'new-theme23/images/projects/skyvogue/4.jpg',
            'figures'     => [
                ['new-theme23/images/blog/kitchen-renovation.jpg', 'Renovation before vacant possession'],
                ['new-theme23/images/blog/paint-roller.jpg', 'Painting and touch-up'],
            ],
            'topic'       => 'Renovation',
            'read_time'   => 8,
            'cta_heading' => 'Planning your renovation?',
            'cta_body'    => 'Talk to the MOKA design team about a custom design for your home.',
            'cta_label'   => 'Speak to our designers',
            'cta_url'     => '/contact',
        ],

        [
            'slug'        => 'airbnb-vs-long-term-rental-malaysia',
            'view'        => 'airbnb-vs-long-term-rental-malaysia',
            'title'       => 'Airbnb vs Long-Term Rental in Malaysia: Which Suits Your Unit? | MOKA',
            'heading'     => 'Airbnb or long-term tenant? How to decide for your unit',
            'description' => 'Short-stay pays more per night but costs more to run, and not every unit suits it. A practical framework for Malaysian owners weighing the two.',
            'published'   => '2026-09-01',
            'updated'     => '2026-09-01',
            'image'       => 'new-theme23/images/blog/keys-house-keychain.jpg',
            'figures'     => [
                ['new-theme23/images/blog/calendar-screen.jpg', 'Occupancy is what separates the two models'],
                ['new-theme23/images/projects/skyawani-4/6.jpg', 'Bedroom, Sky Awani 4'],
            ],
            'topic'       => 'Hosting',
            'read_time'   => 8,
        ],

        [
            'slug'        => 'furnishing-condo-for-airbnb-malaysia',
            'view'        => 'furnishing-condo-for-airbnb-malaysia',
            'title'       => 'How to Furnish a Condo for Airbnb in Malaysia | MOKA',
            'heading'     => 'Furnishing a condo for short-stay: what guests actually notice',
            'description' => 'Where furnishing budget earns its keep, what guests complain about most, and the details that quietly decide whether your listing gets five stars.',
            'published'   => '2026-09-01',
            'updated'     => '2026-09-01',
            'image'       => 'new-theme23/images/projects/skyawani-4/3.jpg',
            'figures'     => [
                ['new-theme23/images/projects/skyawani-4/2.jpg', 'Living area, Sky Awani 4'],
                ['new-theme23/images/projects/skyvogue/3.jpg', 'Innspace interior at SkyVogue'],
            ],
            'topic'       => 'Renovation',
            'read_time'   => 7,
        ],

        [
            'slug'        => 'new-condo-handover-checklist-short-stay',
            'view'        => 'new-condo-handover-checklist-short-stay',
            'title'       => 'New Condo Handover: Getting Your Unit Ready to Host | MOKA',
            'heading'     => 'From handover to first booking: a new-condo checklist',
            'description' => 'Defect inspection, utilities, access cards, building rules and insurance — the handover steps that decide how quickly a new unit can start earning.',
            'published'   => '2026-09-01',
            'updated'     => '2026-09-01',
            'image'       => 'new-theme23/images/blog/house-keys-door.jpg',
            'figures'     => [
                ['new-theme23/images/projects/skyawani-4/1.jpg', 'Living and dining, Sky Awani 4'],
                ['new-theme23/images/blog/notepad-flatlay.jpg', 'Walk the unit with a checklist on handover day'],
            ],
            'topic'       => 'Hosting',
            'read_time'   => 6,
        ],

    ],

];
