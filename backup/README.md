# GraphMind – AI Knowledge Graph

**Stack:** Vue.js 3 + Plain PHP + Neo4j + Groq AI

## Setup

### 1. Set your Groq API Key
Open `backend/config/db.php` and replace `YOUR_GROQ_API_KEY_HERE` with your actual key.

### 2. Make sure Neo4j is running
- Open Neo4j Desktop and start your database
- Default: bolt://localhost:7687 | http://localhost:7474
- Credentials: neo4j / your_neo4j_password

### 3. Start the Backend
Double-click `start-backend.bat`  
→ PHP server runs on http://localhost:8000

### 4. Start the Frontend
Double-click `start-frontend.bat`  
→ Vue app runs on http://localhost:5173

Open http://localhost:5173 in your browser.
