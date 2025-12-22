# How to Connect MongoDB (Client-Side Only)

Since you requested **no Node.js/Express**, we cannot use the standard connection string (`mongodb+srv://...`). Browsers do not support that connection method.

Instead, we must use the **MongoDB Atlas Data API**.

## Steps to Get Your Keys

1.  Log in to your **[MongoDB Atlas Dashboard](https://cloud.mongodb.com)**.
2.  Select your Project and Cluster.
3.  In the left sidebar, click **Data API**.
4.  Click **Enable Data API** / **Create API User**.
5.  **Copy the API Key** immediately (it only shows once).
6.  You will also see a **URL Endpoint** (looks like `https://.../data/v1`). Copy this.

## Update Your Code

Open `d:\antigravity\script.js` and find the top section:

```javascript
const DB_CONFIG = {
    apiKey: 'PASTE_YOUR_API_KEY_HERE', 
    apiUrl: 'PASTE_YOUR_URL_ENDPOINT_HERE',
    cluster: 'Cluster',
    database: 'placement-tracker',
    collection: 'applications'
};
```

Once you paste your **API Key** and **API URL** there, the application will automatically start saving/loading from MongoDB.

For now, the application is using **LocalStorage** so you can continue to work without the database connection.
