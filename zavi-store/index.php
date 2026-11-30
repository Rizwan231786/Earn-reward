<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/x-icon" href="imgs/fav.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ZAVI COLLECTION</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Reset and Base Styles */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background-color: #f8f9fa;
            color: #333;
            line-height: 1.6;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }

        /* Header Styles - Awesome Gradient */
        header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 0;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
            position: relative;
            overflow: hidden;
        }

        header::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(45deg, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0) 50%);
            pointer-events: none;
        }

        

        .logo {
            font-size: 28px;
            font-weight: 700;
            display: flex;
            align-items: center;
            text-shadow: 1px 1px 3px rgba(0, 0, 0, 0.2);
        }

        .logo i {
            margin-right: 10px;
            font-size: 32px;
            color: #ffdd00;
        }

        .nav-links {
            display: flex;
            gap: 25px;
        }

        .nav-links a {
            color: white;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            border-radius: 5px;
        }

        .nav-links a:hover {
            color: #ffdd00;
            background: rgba(255, 255, 255, 0.1);
            transform: translateY(-2px);
        }

    

        /* Hero Section */
        .hero {
            background: linear-gradient(rgba(102, 126, 234, 0.8), rgba(118, 75, 162, 0.8)), url('https://images.unsplash.com/photo-1556742049-0cfed4f6a45d?ixlib=rb-4.0.3&auto=format&fit=crop&w=1350&q=80');
            background-size: cover;
            background-position: center;
            color: white;
            text-align: center;
            padding: 100px 0;
            margin-bottom: 60px;
            border-radius: 0 0 20px 20px;
        }

        .hero h1 {
            font-size: 48px;
            margin-bottom: 20px;
            text-shadow: 2px 2px 5px rgba(0, 0, 0, 0.3);
        }

        .hero p {
            font-size: 22px;
            max-width: 800px;
            margin: 0 auto 30px;
            text-shadow: 1px 1px 3px rgba(0, 0, 0, 0.3);
        }

        .hero-btn {
            display: inline-block;
            background: #ffdd00;
            color: #333;
            padding: 15px 35px;
            border-radius: 50px;
            font-size: 18px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.3s;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
        }

        .hero-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.3);
            background: #ffed4e;
        }

        /* Assurance Badge */
        .assurance-badge {
            display: inline-block;
            background: linear-gradient(135deg, #4CAF50, #45a049);
            color: white;
            padding: 8px 20px;
            border-radius: 50px;
            font-size: 16px;
            font-weight: 600;
            margin: 10px 0;
            box-shadow: 0 3px 10px rgba(76, 175, 80, 0.3);
        }

        .quality-badge {
            display: inline-block;
            background: linear-gradient(135deg, #2196F3, #0b7dda);
            color: white;
            padding: 8px 20px;
            border-radius: 50px;
            font-size: 16px;
            font-weight: 600;
            margin: 10px 0;
            box-shadow: 0 3px 10px rgba(33, 150, 243, 0.3);
        }

        .speed-badge {
            display: inline-block;
            background: linear-gradient(135deg, #ff9800, #e68900);
            color: white;
            padding: 8px 20px;
            border-radius: 50px;
            font-size: 16px;
            font-weight: 600;
            margin: 10px 0;
            box-shadow: 0 3px 10px rgba(255, 152, 0, 0.3);
        }

        .protection-badge {
            display: inline-block;
            background: linear-gradient(135deg, #9C27B0, #7b1fa2);
            color: white;
            padding: 8px 20px;
            border-radius: 50px;
            font-size: 16px;
            font-weight: 600;
            margin: 10px 0;
            box-shadow: 0 3px 10px rgba(156, 39, 176, 0.3);
        }

        .support-badge {
            display: inline-block;
            background: linear-gradient(135deg, #607d8b, #546e7a);
            color: white;
            padding: 8px 20px;
            border-radius: 50px;
            font-size: 16px;
            font-weight: 600;
            margin: 10px 0;
            box-shadow: 0 3px 10px rgba(96, 125, 139, 0.3);
        }

        /* Main Content Sections */
        .section {
            background: white;
            padding: 50px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            margin-bottom: 40px;
        }

        .section-title {
            font-size: 36px;
            margin-bottom: 30px;
            color: #667eea;
            text-align: center;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
        }

        .section-title i {
            color: #764ba2;
        }

        .section-subtitle {
            font-size: 24px;
            margin: 30px 0 20px;
            color: #667eea;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-content {
            font-size: 18px;
            line-height: 1.8;
            margin-bottom: 25px;
        }

        .highlight {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px;
            border-radius: 15px;
            margin: 30px 0;
            text-align: center;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }

        .highlight h2 {
            font-size: 32px;
            margin-bottom: 20px;
        }

        .highlight p {
            font-size: 20px;
            max-width: 800px;
            margin: 0 auto;
        }

        /* Features Grid */
        .features-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 30px;
            margin-top: 40px;
        }

        .feature-card {
            background: #f8f9fa;
            padding: 30px;
            border-radius: 10px;
            text-align: center;
            transition: all 0.3s;
            border: 2px solid transparent;
            position: relative;
        }

        .feature-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            border-color: #667eea;
        }

        .feature-icon {
            font-size: 50px;
            color: #667eea;
            margin-bottom: 20px;
        }

        .feature-title {
            font-size: 22px;
            margin-bottom: 15px;
            color: #333;
        }

        .feature-desc {
            font-size: 16px;
            color: #666;
        }

        /* Delivery Info */
        .delivery-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 30px;
            margin-top: 30px;
        }

        .delivery-card {
            background: #f0f2ff;
            padding: 25px;
            border-radius: 10px;
            text-align: center;
            border-left: 5px solid #667eea;
            position: relative;
        }

        .delivery-card h3 {
            font-size: 20px;
            margin-bottom: 15px;
            color: #333;
        }

        .delivery-card p {
            font-size: 18px;
            font-weight: 600;
            color: #667eea;
        }

        /* Policy List */
        .policy-list {
            list-style: none;
            margin-top: 20px;
        }

        .policy-list li {
            padding: 15px 0;
            border-bottom: 1px solid #eee;
            display: flex;
            align-items: flex-start;
            gap: 15px;
        }

        .policy-list li:last-child {
            border-bottom: none;
        }

        .policy-list i {
            color: #667eea;
            font-size: 20px;
            margin-top: 5px;
        }

        .policy-text h4 {
            font-size: 20px;
            margin-bottom: 8px;
            color: #333;
        }

        .policy-text p {
            font-size: 16px;
            color: #666;
        }

        /* Read More Button */
        .read-more {
            text-align: center;
            margin-top: 40px;
        }

        .read-more-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 15px 40px;
            border-radius: 50px;
            font-size: 18px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
            margin: 10px;
        }

        .read-more-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(102, 126, 234, 0.4);
        }

        .secondary-btn {
            background: #f0f0f0;
            color: #333;
        }

        .secondary-btn:hover {
            background: #e0e0e0;
        }

        /* Policy Details */
        .policy-details {
            display: none;
            background: #f9f9f9;
            padding: 25px;
            border-radius: 10px;
            margin-top: 20px;
            border-left: 4px solid #667eea;
        }

        .policy-details.active {
            display: block;
        }

        .policy-details h4 {
            font-size: 20px;
            margin-bottom: 15px;
            color: #333;
        }

        .policy-details ul {
            margin-left: 20px;
            margin-bottom: 15px;
        }

        .policy-details li {
            margin-bottom: 10px;
        }

        /* Footer - Awesome Gradient matching header */
        footer {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 50px 0 20px;
            position: relative;
            overflow: hidden;
            margin-top: 60px;
        }

        footer::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(45deg, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0) 50%);
            pointer-events: none;
        }

        .footer-content {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 30px;
            margin-bottom: 30px;
            position: relative;
            z-index: 1;
        }

        .footer-column h3 {
            font-size: 18px;
            margin-bottom: 20px;
            position: relative;
            padding-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .footer-column h3::after {
            content: "";
            position: absolute;
            left: 0;
            bottom: 0;
            width: 40px;
            height: 2px;
            background: #ffdd00;
        }

        .footer-links {
            list-style: none;
        }

        .footer-links li {
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .footer-links a {
            color: #e0e0e0;
            text-decoration: none;
            transition: color 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .footer-links a:hover {
            color: #ffdd00;
        }

        .footer-links i {
            width: 20px;
            text-align: center;
            color: #ffdd00;
        }

        .social-icons {
            display: flex;
            gap: 15px;
            margin-top: 20px;
        }

        .social-icons a {
            color: white;
            font-size: 20px;
            transition: all 0.3s;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.1);
        }

        .social-icons a:hover {
            color: #ffdd00;
            transform: translateY(-3px);
            background: rgba(255, 255, 255, 0.2);
        }

        .footer-bottom {
            text-align: center;
            padding-top: 20px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            font-size: 14px;
            color: #ccc;
            position: relative;
            z-index: 1;
        }

        /* Responsive Design */
        @media (max-width: 992px) {
            .footer-content {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .features-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .header-content {
            ;
            }
            
            .nav-links {
                flex-wrap: wrap;
                justify-content: center;
            }
            
            .footer-content {
                grid-template-columns: 1fr;
            }
            
            .features-grid {
                grid-template-columns: 1fr;
            }
            
            .hero h1 {
                font-size: 36px;
            }
            
            .hero p {
                font-size: 18px;
            }
            
            .section-title {
                font-size: 28px;
            }
            
            .section {
                padding: 30px 20px;
            }
        }
        /* header design */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background-color: #f8f9fa;
            color: #333;
            line-height: 1.6;
        }

        .container-header {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }

        /* Header Styles - Awesome Gradient */
        header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 0;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
            position: relative;
            overflow: hidden;
        }

        header::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(45deg, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0) 50%);
            pointer-events: none;
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: relative;
            z-index: 1;
        }

        .logo {
            font-size: 28px;
            font-weight: 700;
            display: flex;
            align-items: center;
            text-shadow: 1px 1px 3px rgba(0, 0, 0, 0.2);
        }

        .logo i {
            margin-right: 10px;
            font-size: 32px;
            color: #ffdd00;
        }

        .nav-links {
            display: flex;
            gap: 25px;
        }

        .nav-links a {
            color: white;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            border-radius: 5px;
        }

        .nav-links a:hover {
            color: #ffdd00;
            background: rgba(255, 255, 255, 0.1);
            transform: translateY(-2px);
        }

        .header-actions {
            display: flex;
            gap: 15px;
        }

        .header-actions i {
            font-size: 20px;
            cursor: pointer;
            transition: all 0.3s;
            padding: 10px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.1);
        }

        .header-actions i:hover {
            transform: scale(1.1);
            background: rgba(255, 255, 255, 0.2);
            color: #ffdd00;
        }

        /* Mobile Menu Toggle */
        .mobile-menu-toggle {
            display: none;
            background: none;
            border: none;
            color: white;
            font-size: 24px;
            cursor: pointer;
            padding: 5px;
        }

        /* Country Restriction Popup */
        .country-popup {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            z-index: 2000;
            justify-content: center;
            align-items: center;
        }

        .country-popup.active {
            display: flex;
        }

        .popup-content {
            background: white;
            padding: 40px;
            border-radius: 15px;
            text-align: center;
            max-width: 500px;
            width: 90%;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
            animation: popupAppear 0.3s ease-out;
        }

        @keyframes popupAppear {
            from {
                opacity: 0;
                transform: scale(0.8) translateY(-20px);
            }
            to {
                opacity: 1;
                transform: scale(1) translateY(0);
            }
        }

        .popup-icon {
            font-size: 60px;
            color: #ff6b6b;
            margin-bottom: 20px;
        }

        .popup-title {
            font-size: 24px;
            margin-bottom: 15px;
            color: #333;
        }

        .popup-message {
            font-size: 16px;
            color: #666;
            margin-bottom: 25px;
            line-height: 1.6;
        }

        .popup-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 12px 30px;
            border-radius: 50px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }

        .popup-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }

        /* Responsive Design */
        @media (max-width: 992px) {
            .nav-links {
                gap: 15px;
            }
            
            .logo {
                font-size: 24px;
            }
            
            .logo i {
                font-size: 28px;
            }
        }

        @media (max-width: 895px) {
            .header-content {
                flex-wrap: wrap;
            }
            
            .logo {
                flex: 1;
            }
            
            .mobile-menu-toggle {
                display: block;
            }
            
            .nav-links {
                display: none;
                width: 100%;
                flex-direction: column;
                gap: 10px;
                margin-top: 15px;
                padding: 15px;
                background: rgba(255, 255, 255, 0.1);
                border-radius: 10px;
            }
            
            .nav-links.active {
                display: flex;
            }
            
            .nav-links a {
                justify-content: center;
                padding: 12px;
            }
            
            .header-actions {
                gap: 10px;
            }
        }

        @media (max-width: 480px) {
            .header-content {
                gap: 15px;
            }
            
            .logo {
                width: 100%;
            }
            
            .mobile-menu-toggle {
                position: absolute;
                       right: -8px;
        top: 2px;
            }
            
            .header-actions {
                width: 100%;
                justify-content: center;
            }
            
            .popup-content {
                padding: 30px 20px;
            }
            
            .popup-title {
                font-size: 20px;
            }
        }

        /* end header design */
        /* ... (end header design) ... */
    </style>
    
</head>
<body>
    <!-- Header Section -->
     <header>
        <div class="container-header">
            <div class="header-content">
                <a href="/" style="color: white;
    text-decoration: none;">
                <div class="logo">
                    <img src="imgs/logo1.png" style="width: 60px;">
                    ZAVI COLLECTION
                </div>
                </a>
                <button class="mobile-menu-toggle" id="mobile-menu-toggle">
                    <i class="fas fa-bars"></i>
                </button>
               
                
                <div class="nav-links" id="nav-links">
                    <a href="/"><i class="fas fa-home"></i> Home</a>
                       <a href="about"><i class="fas fa-info-circle"></i> About</a>
                    <a href="contact"><i class="fas fa-envelope"></i> Contact</a>
                    <a href="returns"><i class="fas fa-undo-alt"></i> Returns</a>
                    <a href="faq"><i class="fas fa-question-circle"></i> FAQ</a>
                 
                </div>
                
                
            </div>
        </div>
    </header>
     
        </section>

        <!-- Policies Section -->
        <section class="section">
            <h2 class="section-title"><i class="fas fa-file-contract"></i> Our Policies</h2>
            
            <ul class="policy-list">
                <li>
                    <i class="fas fa-undo-alt"></i>
                    <div class="policy-text">
                        <h4>Easy Return Policy <span class="assurance-badge">Hassle-Free</span></h4>
                        <p>Not satisfied with your purchase? No problem! We offer a hassle-free 14-day return policy. If the product doesn't meet your expectations, simply contact our customer service, and we'll guide you through the easy return process.</p>
                    </div>
                </li>
                <div class="policy-details" id="return-policy-details">
                    <h4>Detailed Return Policy Information</h4>
                    <p>Our customer-friendly return policy ensures your complete satisfaction:</p>
                    <ul>
                        <li><strong>14-Day Return Window:</strong> You have 14 days from the date of delivery to initiate a return.</li>
                        <li><strong>Condition Requirements:</strong> Products must be in original condition with all tags and packaging intact.</li>
                        <li><strong>Return Process:</strong> Contact our customer service team to get a return authorization and shipping label.</li>
                        <li><strong>Refund Timeline:</strong> Refunds are processed within 3-5 business days after we receive the returned item.</li>
                        <li><strong>Return Shipping:</strong> Free return shipping for defective or incorrect items.</li>
                    </ul>
                    <p>For electronics and special category items, additional conditions may apply. Please refer to our complete return policy document for detailed information.</p>
                </div>
                
                <li>
                    <i class="fas fa-exchange-alt"></i>
                    <div class="policy-text">
                        <h4>Product Exchange Policy <span class="assurance-badge">Simple Process</span></h4>
                        <p>Received the wrong item or size? We make exchanges simple and straightforward. Within 7 days of delivery, you can exchange your product for the correct one or choose a different item of equal value.</p>
                    </div>
                </li>
                <div class="policy-details" id="exchange-policy-details">
                    <h4>Detailed Exchange Policy Information</h4>
                    <p>Our exchange policy is designed to make things right when you're not completely satisfied:</p>
                    <ul>
                        <li><strong>7-Day Exchange Window:</strong> Exchanges must be requested within 7 days of delivery.</li>
                        <li><strong>Eligible Items:</strong> Most products are eligible for exchange unless marked as final sale.</li>
                        <li><strong>Condition Requirements:</strong> Items must be unused, in original packaging with all accessories.</li>
                        <li><strong>Exchange Process:</strong> Contact customer support to initiate the exchange process.</li>
                        <li><strong>Size/Color Exchanges:</strong> Free exchanges for size or color changes when available.</li>
                        <li><strong>Price Differences:</strong> If exchanging for a higher-priced item, you'll pay the difference.</li>
                    </ul>
                    <p>Some restrictions apply to personalized, intimate, or software products. Contact our support team for specific exchange eligibility.</p>
                </div>
                
                <li>
                    <i class="fas fa-shield-alt"></i>
                    <div class="policy-text">
                        <h4>Quality Assurance <span class="quality-badge">Premium Quality</span></h4>
                        <p>Every product we import undergoes strict quality checks to ensure you receive only the best. We stand behind the quality of all our products with comprehensive warranty support.</p>
                    </div>
                </li>
                <div class="policy-details" id="quality-policy-details">
                    <h4>Detailed Quality Assurance Information</h4>
                    <p>We take quality seriously and have implemented multiple checkpoints:</p>
                    <ul>
                        <li><strong>Supplier Vetting:</strong> All our international suppliers undergo rigorous qualification processes.</li>
                        <li><strong>Pre-Shipment Inspection:</strong> Products are inspected before leaving the country of origin.</li>
                        <li><strong>Customs Clearance Check:</strong> Additional quality checks during customs clearance in Pakistan.</li>
                        <li><strong>Final Quality Control:</strong> Every product undergoes final inspection before shipping to customers.</li>
                        <li><strong>Warranty Support:</strong> Manufacturer warranties are honored and supported by our team.</li>
                        <li><strong>Quality Certifications:</strong> We maintain ISO 9001 standards for our quality management system.</li>
                    </ul>
                    <p>Our quality assurance team consists of experienced professionals who understand international quality standards and local market requirements.</p>
                </div>
                
                <li>
                    <i class="fas fa-user-shield"></i>
                    <div class="policy-text">
                        <h4>Privacy Policy <span class="protection-badge">Secure & Protected</span></h4>
                        <p>Your privacy is our priority. We have strict policies to protect your personal information and ensure secure transactions.</p>
                    </div>
                </li>
                <div class="policy-details" id="privacy-policy-details">
                    <h4>Detailed Privacy Policy Information</h4>
                    <p>We are committed to protecting your personal information and privacy:</p>
                    <ul>
                        <li><strong>Data Collection:</strong> We only collect necessary information to process your orders and improve your shopping experience.</li>
                        <li><strong>Information Usage:</strong> Your data is used solely for order processing, delivery, and customer service.</li>
                        <li><strong>Data Protection:</strong> We implement industry-standard security measures including SSL encryption.</li>
                        <li><strong>Third-Party Sharing:</strong> We never sell your data and only share with essential service providers (shipping carriers, payment processors).</li>
                        <li><strong>Your Rights:</strong> You have the right to access, correct, or delete your personal information.</li>
                        <li><strong>Cookies:</strong> We use cookies to enhance your browsing experience and analyze website traffic.</li>
                    </ul>
                    <p>Our complete privacy policy document provides detailed information about how we collect, use, and protect your data.</p>
                </div>
                
                <li>
                    <i class="fas fa-headset"></i>
                    <div class="policy-text">
                        <h4>Customer Support <span class="support-badge">Always Available</span></h4>
                        <p>Our dedicated customer support team is available 7 days a week to assist you with any questions or concerns. We believe in building lasting relationships with our customers through exceptional service.</p>
                    </div>
                </li>
                <div class="policy-details" id="support-policy-details">
                    <h4>Detailed Customer Support Information</h4>
                    <p>We provide comprehensive customer support through multiple channels:</p>
                    <ul>
                        <li><strong>24/7 Support:</strong> Round-the-clock customer service via phone, email, and live chat.</li>
                        <li><strong>Multiple Languages:</strong> Support available in Urdu, English, and regional languages.</li>
                        <li><strong>Expert Assistance:</strong> Our team includes product specialists and import experts.</li>
                        <li><strong>Response Time:</strong> We commit to response within 2 hours for urgent inquiries.</li>
                        <li><strong>After-Sales Support:</strong> Continuous support even after your purchase is delivered.</li>
                        <li><strong>Technical Support:</strong> Specialized technical assistance for electronics and complex products.</li>
                    </ul>
                    <p>Contact us through any channel, and our trained representatives will provide prompt, professional assistance for all your needs.</p>
                </div>
            </ul>
            
            <div class="read-more">
                <button class="read-more-btn" onclick="togglePolicy('return-policy-details')">
                    <i class="fas fa-undo-alt"></i> Read Return Policy Details
                </button>
                <button class="read-more-btn" onclick="togglePolicy('exchange-policy-details')">
                    <i class="fas fa-exchange-alt"></i> Read Exchange Policy Details
                </button>
                <button class="read-more-btn" onclick="togglePolicy('quality-policy-details')">
                    <i class="fas fa-shield-alt"></i> Read Quality Policy Details
                </button>
                <button class="read-more-btn" onclick="togglePolicy('privacy-policy-details')">
                    <i class="fas fa-user-shield"></i> Read Privacy Policy Details
                </button>
                <button class="read-more-btn" onclick="togglePolicy('support-policy-details')">
                    <i class="fas fa-headset"></i> Read Support Policy Details
                </button>
            </div>
        </section>

        <!-- Why Choose Us Section -->
        <section class="section">
            <h2 class="section-title"><i class="fas fa-award"></i> Why Choose ZAVI COLLECTION?</h2>
            
            <div class="features-grid">
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-globe"></i>
                    </div>
                    <h3 class="feature-title">Global Sourcing</h3>
                    <p class="feature-desc">Thoughtfully designed clothing in premium, natural fabrics</p>
                    <div class="quality-badge">Worldwide Network</div>
                </div>
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-bolt"></i>
                    </div>
                    <h3 class="feature-title">Fastest Delivery</h3>
                    <p class="feature-desc">Quickest international shipping times in Pakistan with multiple delivery options</p>
                    <div class="speed-badge">Express Service</div>
                </div>
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <h3 class="feature-title">Quality Assured</h3>
                    <p class="feature-desc">Rigorous quality checks on all imported products with warranty support</p>
                    <div class="quality-badge">Premium Quality</div>
                </div>
              
            </div>
            
            <div class="read-more">
               
            </div>
        </section>
    </div>

    <!-- Footer Section -->
    <footer>
        <div class="container">
            <div class="footer-content">
                <div class="footer-column">
                    <h3><i class="fas fa-globe-europe"></i> ZAVI COLLECTION</h3>
                    <p><i class="fas fa-quote-left"></i> Modern clothing for women and men — premium fabrics, fair prices, fast nationwide delivery.</p>
                
                </div>
                <div class="footer-column">
                    <h3><i class="fas fa-link"></i> Quick Links</h3>
                    <ul class="footer-links">
                        <li><a href="/"><i class="fas fa-home"></i> Home</a></li>
                        <li><a href="about"><i class="fas fa-info-circle"></i> About Us</a></li>
                    </ul>
                </div>
                <div class="footer-column">
                    <h3><i class="fas fa-headset"></i> Customer Service</h3>
                    <ul class="footer-links">
                        <li><a href="contact"><i class="fas fa-envelope"></i> Contact Us</a></li>
                        <li><a href="policy"><i class="fas fa-shipping-fast"></i> Shipping Policy</a></li>
                        <li><a href="returns"><i class="fas fa-undo-alt"></i> Returns & Refunds</a></li>
                        <li><a href="faq"><i class="fas fa-question-circle"></i> FAQ</a></li>
                        <li><a href="returns"><i class="fas fa-exchange-alt"></i> Exchange Policy</a></li>
                    </ul>
                </div>
                <div class="footer-column">
                    <h3><i class="fas fa-address-card"></i> Contact Info</h3>
                    <ul class="footer-links">
                        <li><i class="fas fa-map-marker-alt"></i> Islamabad,Lahore,Faisalabad, Pakistan</li>
                        <li><i class="fas fa-phone"></i> +92 300 1234567</li>
                        <li><i class="fas fa-envelope"></i> info@zavicollection.pk</li>
                        <li><i class="fas fa-clock"></i> Mon-Sun: 9AM-11PM</li>
                    </ul>
                </div>
            </div>
            <div class="footer-bottom">
                <p><i class="far fa-copyright"></i> 2020 ZAVI COLLECTION. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <script>
        // Simple animation for elements when they come into view
        document.addEventListener('DOMContentLoaded', function() {
            // Add hover effects to feature cards
            const featureCards = document.querySelectorAll('.feature-card');
            featureCards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-10px)';
                });
                
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                });
            });
            
            // Add click effect to read more buttons
            const readMoreBtns = document.querySelectorAll('.read-more-btn');
            readMoreBtns.forEach(btn => {
                btn.addEventListener('click', function() {
                    if (!this.classList.contains('secondary-btn')) {
                        this.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Loading...';
                        setTimeout(() => {
                            this.innerHTML = '<i class="fas fa-check"></i> Policy Details Loaded';
                        }, 1500);
                    }
                });
            });
        });

        // Toggle policy details
        function togglePolicy(policyId) {
            const policyDetails = document.getElementById(policyId);
            policyDetails.classList.toggle('active');
            
            // Scroll to the policy details
            if (policyDetails.classList.contains('active')) {
                policyDetails.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }
    </script>
</body>
</html>