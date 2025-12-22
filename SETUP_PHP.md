# How to Run with PHP Backend

1. **Install Dependencies**
   Run the following command in the `antigravity` root directory to install the MongoDB PHP Library:
   ```bash
   composer install
   ```

2. **Start PHP Server**
   Start the built-in PHP server pointing to the `api` directory as the root for requests, or easier, just from root:
   ```bash
   php -S localhost:8000
   ```
   
   If you use XAMPP/WAMP, ensure your `mongo` extension is enabled in `php.ini`.

3. **Check .env**
   Ensure your `.env` file has the `MONGO_URI` set correctly:
   ```env
   MONGO_URI=mongodb+srv://aswinchacko:<db_password>@cluster.ftqhfps.mongodb.net/?appName=Cluster
   ```

4. **Run Application**
   Open `d:\antigravity\index.html` in your browser. It will now fetch data from `http://localhost:8000/api/index.php`.
