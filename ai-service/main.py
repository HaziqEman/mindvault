from fastapi import FastAPI
from sentence_transformers import SentenceTransformer

app = FastAPI()

# Load our pretrained embedding model
model = SentenceTransformer("all-MiniLM-L6-v2")


@app.get("/")
def home():
    return {
        "message": "MindVault AI Service is running!"
    }


@app.post("/embed")
def generate_embeddings(data: dict):

    #Receive texts from the request body
    texts = data.get("texts", [])

    if not texts:
        return {"embeddings": []}

    # Convert text into numerical vectors
    embeddings = model.encode(texts)

    return {
        "embeddings": embeddings.tolist()
    }
