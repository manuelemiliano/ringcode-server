import os
from dotenv import load_dotenv
import boto3
from botocore.client import Config

# Cargamos el .env de la raíz del proyecto
load_dotenv(os.path.join(os.path.dirname(__file__), '../../.env'))

class S3Manager:
    def __init__(self):
        # Ahora sí, os.getenv funcionará con los valores de tu .env
        self.endpoint = os.getenv('AWS_ENDPOINT')
        self.bucket = os.getenv('AWS_BUCKET')
        self.access_key = os.getenv('AWS_ACCESS_KEY_ID')
        self.secret_key = os.getenv('AWS_SECRET_ACCESS_KEY')
        self.region = os.getenv('AWS_DEFAULT_REGION', 'us-east-1')

        self.s3 = boto3.client(
            's3',
            aws_access_key_id=self.access_key,
            aws_secret_access_key=self.secret_key,
            region_name=self.region,
            endpoint_url=self.endpoint,
            config=Config(signature_version='s3v4')
        )

    def upload(self, local_path, s3_path):
        try:
            print(f"Intentando subir {local_path} a {self.bucket}/{s3_path} en {self.endpoint}")
            self.s3.upload_file(
                local_path, 
                self.bucket, 
                s3_path,
                ExtraArgs={'ContentType': 'image/svg+xml'}
            )
            return True
        except Exception as e:
            # Esto aparecerá en los logs de Horizon o en el campo 'exception' si falla el Job
            print(f"ERROR CRÍTICO EN S3_HELPER: {str(e)}")
            return False