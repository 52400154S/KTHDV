import os
from sqlalchemy.ext.asyncio import async_sessionmaker, create_async_engine
from sqlalchemy.orm import declarative_base

# SQLite (aiosqlite) để chạy ngay, giống Pet Service.
DATABASE_URL = os.environ.get("SHOP_DB_URL", "sqlite+aiosqlite:///./shop.db")  # Docker đặt SHOP_DB_URL tới thư mục /data

engine = create_async_engine(DATABASE_URL)
SessionLocal = async_sessionmaker(bind=engine, expire_on_commit=False, autoflush=False)
Base = declarative_base()


async def get_db():
    async with SessionLocal() as db:
        yield db